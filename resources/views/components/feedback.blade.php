{{-- Global confirm dialog + centered success/error messages. Driven by resources/js/dialog.js. --}}
@php
    $ok = session('ok') ?? session('status') ?? session('success');
    $ok = is_string($ok) ? $ok : null;
    $err = is_string(session('error')) ? session('error') : null;
@endphp
<div id="app-feedback"
     data-cancel="{{ __('ui.cancel') }}" data-continue="{{ __('ui.continue') }}" data-confirm-title="{{ __('ui.confirm_title') }}"
     data-input-required="{{ __('ui.reason_required') }}"
     data-err-network="{{ __('ui.err_network') }}" data-err403="{{ __('ui.err_403') }}" data-err404="{{ __('ui.err_404') }}"
     data-err419="{{ __('ui.err_419') }}" data-err429="{{ __('ui.err_429') }}" data-err500="{{ __('ui.err_500') }}"
     data-err503="{{ __('ui.err_503') }}" data-err4xx="{{ __('ui.err_4xx') }}">

    <div id="app-flash" hidden data-ok="{{ $ok }}" data-error="{{ $err }}"></div>

    {{-- Confirm dialog --}}
    <div id="app-dialog" hidden class="fixed inset-0 z-[70] flex items-center justify-center p-4">
        <div class="absolute inset-0 bg-slate-950/50" data-dialog-backdrop></div>
        <div role="alertdialog" aria-modal="true" aria-labelledby="app-dialog-title" aria-describedby="app-dialog-body"
             class="relative w-full max-w-md rounded-2xl bg-white p-5 shadow-xl ring-1 ring-slate-200 sm:p-6 dark:bg-slate-900 dark:ring-white/10">
            <h2 id="app-dialog-title" class="text-lg font-semibold text-slate-900 dark:text-slate-100"></h2>
            <p id="app-dialog-body" class="mt-2 text-sm text-slate-600 dark:text-slate-300"></p>
            <label class="mt-4 block" data-dialog-input hidden>
                <span class="label"></span>
                <textarea rows="2" maxlength="150" class="input mt-1 w-full"></textarea>
                <p class="field-error" data-dialog-input-error role="alert" hidden></p>
            </label>
            <div class="mt-6 flex flex-col-reverse gap-2 sm:flex-row sm:justify-end">
                <button type="button" class="btn min-h-11" data-dialog-cancel>{{ __('ui.cancel') }}</button>
                <button type="button" class="btn btn-danger min-h-11" data-dialog-confirm>{{ __('ui.continue') }}</button>
            </div>
        </div>
    </div>

    {{-- Centered success message (auto-dismiss ~2s) --}}
    <div class="pointer-events-none fixed inset-0 z-[65] flex items-center justify-center p-4" aria-live="polite" role="status">
        <div id="app-success" hidden class="pointer-events-auto flex max-w-sm flex-col items-center gap-2 rounded-2xl bg-white px-6 py-5 text-center shadow-xl ring-1 ring-slate-200 dark:bg-slate-900 dark:ring-white/10">
            <span class="flex h-11 w-11 items-center justify-center rounded-full bg-emerald-50 text-emerald-700 dark:bg-emerald-500/15 dark:text-emerald-300"><x-icon name="check" class="h-6 w-6" /></span>
            <p class="text-sm font-medium text-slate-800 dark:text-slate-100" data-text></p>
            <button type="button" class="btn min-h-11" data-action hidden></button>
        </div>
    </div>

    {{-- Centered error message (stays until dismissed; Retry when the action can be repeated) --}}
    <div class="pointer-events-none fixed inset-0 z-[66] flex items-center justify-center p-4" role="alert">
        <div id="app-error" hidden class="pointer-events-auto w-full max-w-sm rounded-2xl bg-white p-5 shadow-xl ring-1 ring-rose-200 dark:bg-slate-900 dark:ring-rose-500/30">
            <div class="flex items-start gap-3">
                <x-icon name="alert" class="mt-0.5 h-5 w-5 shrink-0 text-rose-600" />
                <p class="flex-1 text-sm text-slate-800 dark:text-slate-100" data-text></p>
            </div>
            <p class="mt-2 text-xs text-slate-500" data-reference hidden>{{ __('ui.reference') }} <code class="font-mono"></code>
                <button type="button" class="ml-1 min-h-11 px-1 underline" data-copy>{{ __('ui.copy') }}</button></p>
            <div class="mt-4 flex justify-end gap-2">
                <button type="button" class="btn min-h-11" data-dismiss>{{ __('ui.close') }}</button>
                <button type="button" class="btn btn-primary min-h-11" data-retry hidden>{{ __('ui.try_again') }}</button>
            </div>
        </div>
    </div>
</div>
