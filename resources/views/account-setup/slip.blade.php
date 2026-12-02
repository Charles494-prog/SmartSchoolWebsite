<x-layouts.app :title="__('accounts.slip_title')">
    <div class="mx-auto max-w-2xl space-y-4">
        <div class="flex flex-wrap items-center justify-between gap-2 print:hidden">
            <a class="link text-sm" href="{{ route('students.show', $s) }}">&larr; {{ $s->full_name }}</a>
            <div class="flex flex-wrap gap-2">
                @if($invite)<button type="button" x-data x-on:click="window.print()" class="btn min-h-11">{{ __('accounts.print') }}</button>@endif
                <form method="post" action="{{ route('students.account.resend', $s) }}">
                    @csrf
                    <button class="btn min-h-11">{{ $invite ? __('accounts.resend') : __('accounts.new_link') }}</button>
                </form>
            </div>
        </div>

        @if($invite)
            {{-- Half an A4 page: cut along the line and hand to the student or parent. --}}
            <section class="card mx-auto w-full max-w-[190mm] border-2 border-dashed print:min-h-[140mm] print:border-slate-400 print:shadow-none" aria-label="{{ __('accounts.slip_title') }}">
                <p class="text-xs font-semibold tracking-wide text-slate-500 uppercase">{{ \App\Models\Setting::get('school_name') }}</p>
                <h1 class="mt-1 text-xl font-bold">{{ __('accounts.slip_title') }}</h1>
                <div class="mt-4 grid items-start gap-6 sm:grid-cols-[1fr_auto]">
                    <dl class="space-y-3 text-sm">
                        <div><dt class="text-slate-500">{{ __('accounts.student') }}</dt><dd class="text-base font-semibold">{{ $s->full_name }}</dd></div>
                        <div><dt class="text-slate-500">{{ __('accounts.student_no') }}</dt><dd class="font-mono text-lg font-bold">{{ $s->student_no }}</dd></div>
                        <div><dt class="text-slate-500">{{ __('accounts.setup_code') }}</dt><dd class="font-mono text-lg font-bold tracking-widest">{{ $invite->code }}</dd></div>
                        <div><dt class="text-slate-500">{{ __('accounts.valid_until') }}</dt><dd>{{ $invite->expires_at->format('M j, Y g:i A') }}</dd></div>
                    </dl>
                    <div class="text-center">
                        <img src="{{ $qr }}" alt="{{ __('accounts.qr_alt') }}" class="mx-auto h-44 w-44 bg-white p-1">
                        <p class="mt-1 text-xs text-slate-500">{{ __('accounts.scan') }}</p>
                    </div>
                </div>
                <ol class="mt-5 list-decimal space-y-1 pl-5 text-sm text-slate-700 dark:text-slate-300">
                    <li>{{ __('accounts.slip_step1') }}</li>
                    <li>{{ __('accounts.slip_step2', ['url' => $codeUrl]) }}</li>
                    <li>{{ __('accounts.slip_step3') }}</li>
                </ol>
                <p class="mt-4 text-xs text-slate-500">{{ __('accounts.slip_note') }}</p>
            </section>
            @if($invite->email)<p class="text-center text-sm text-slate-500 print:hidden">{{ __('accounts.link_sent', ['email' => $invite->email]) }}</p>@endif
        @else
            <x-empty :title="__('accounts.no_link')" />
        @endif
    </div>
</x-layouts.app>
