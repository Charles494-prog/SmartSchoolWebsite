@php
    $steps = \App\Support\PhoneAddress::steps();
    $qr = $phone['ready'] ? \App\Support\Qr::dataUri($phone['url'], 480) : null;
@endphp
@if($phone['problem'])
    <x-alert type="warning" :title="__('mobile.fix_'.$phone['problem'].'_title')" data-testid="phone-problem">
        <p class="break-words">{{ __('mobile.fix_'.$phone['problem'], ['address' => $phone['address']]) }}</p>
        @if($phone['suggestion'])
            <p class="mt-1">{{ __('mobile.fix_help') }}</p>
            <form method="POST" action="{{ route('mobile.address') }}" class="mt-3">@csrf<button class="btn btn-primary min-h-11 max-w-full break-all">{{ __('mobile.fix_button', ['address' => $phone['suggestion']]) }}</button></form>
        @elseif(in_array($phone['problem'], ['this_computer', 'old_network'], true))
            <p class="mt-1">{{ __('mobile.fix_no_network') }}</p>
        @endif
    </x-alert>
@endif
@if($qr)
<section class="card grid items-center gap-6 p-4 sm:p-6 md:grid-cols-2 md:gap-8" data-testid="phone-setup" x-data="{
    async show() {
        try { await document.documentElement.requestFullscreen?.(); } catch (e) {}
        this.$refs.full.showModal();
    },
    hide() { if (document.fullscreenElement) document.exitFullscreen(); },
}">
    <div class="space-y-4">
        <div class="mx-auto w-full max-w-80 rounded-xl border border-slate-200 bg-[#fff] p-3 dark:border-white/10">
            <img src="{{ $qr }}" alt="{{ __('mobile.qr_alt', ['address' => $phone['url']]) }}" class="block h-auto w-full" data-testid="phone-qr">
        </div>
        <div class="flex flex-wrap justify-center gap-2">
            <a href="{{ route('mobile.print') }}" target="_blank" class="btn btn-primary min-h-11">{{ __('mobile.print_poster') }}</a>
            <button type="button" class="btn min-h-11" x-on:click="show()">{{ __('mobile.full_screen') }}</button>
            <a href="{{ route('mobile.picture') }}" download="e-skwela-phone-qr.png" class="btn min-h-11">{{ __('mobile.save_picture') }}</a>
        </div>
    </div>
    <div>
        <h2 class="mb-4 text-lg font-semibold">{{ __('mobile.steps_title') }}</h2>
        @if($phone['wifi_only'])<p class="mb-4 font-medium text-slate-900 dark:text-white" data-testid="wifi-first">{{ __('mobile.step_wifi') }}</p>@endif
        <x-number-steps :steps="$steps" />
    </div>
    <dialog x-ref="full" x-on:close="hide()" x-on:fullscreenchange.document="if (! document.fullscreenElement && $refs.full.open) $refs.full.close()" class="m-0 h-dvh max-h-none w-screen max-w-none overflow-y-auto bg-[#fff] p-4 text-[#1f2328] sm:p-8" aria-label="{{ __('mobile.steps_title') }}" data-testid="phone-full">
        <button type="button" class="absolute top-4 right-4 min-h-11 rounded-lg border border-[#8b9098] px-4 text-base font-semibold" x-on:click="$refs.full.close()">{{ __('mobile.close') }}</button>
        <div class="mx-auto flex min-h-full max-w-6xl flex-col items-center justify-center gap-6 pt-14 lg:flex-row lg:gap-12 lg:pt-0">
            <img src="{{ $qr }}" alt="{{ __('mobile.qr_alt', ['address' => $phone['url']]) }}" class="h-auto w-[min(80vw,75vh)] shrink-0 lg:w-[min(50vw,80vh)]">
            <div class="max-w-lg space-y-5 text-xl sm:text-2xl">
                <p class="font-bold">{{ \App\Support\School::name() ?: 'E-Skwela' }}</p>
                @if($phone['wifi_only'])<p class="font-semibold">{{ __('mobile.step_wifi') }}</p>@endif
                <ol class="list-decimal space-y-4 pl-8">@foreach($steps as $step)<li>{{ $step }}</li>@endforeach</ol>
            </div>
        </div>
    </dialog>
</section>
@endif
