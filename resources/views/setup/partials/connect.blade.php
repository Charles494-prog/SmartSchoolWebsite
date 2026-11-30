{{-- Section 1.10: one question, three choices, plus "Test connection". Shared by the wizard and Settings. --}}
@php $mode = old('deployment_mode', \App\Support\School::mode()); @endphp
<div class="space-y-4" x-data="{ mode: @js($mode), busy: false, result: null, error: '',
        async test() {
            this.busy = true; this.error = '';
            try {
                const r = await fetch(@js(route('connection.test')), { method: 'POST', headers: { 'Accept': 'application/json', 'X-CSRF-TOKEN': document.querySelector('meta[name=csrf-token]')?.content ?? @js(csrf_token()) } });
                if (!r.ok) throw new Error();
                this.result = await r.json();
            } catch (e) { this.error = 'The test could not run. Try again in a minute.'; }
            this.busy = false;
        } }">
    <p class="text-sm text-slate-600">"Wi-Fi" here only means your school network. What matters is whether this server can reach the internet, and whether people outside can reach it.</p>
    <fieldset class="grid gap-3">
        <legend class="sr-only">How E-Skwela runs</legend>
        @foreach(\App\Support\School::MODES as $v => [$t, $d])
            <label class="flex min-h-11 cursor-pointer gap-3 rounded-xl border border-slate-200 p-4 has-[:checked]:border-brand-600 has-[:checked]:ring-1 has-[:checked]:ring-brand-600 dark:border-white/10">
                <input type="radio" name="deployment_mode" value="{{ $v }}" x-model="mode" class="mt-1">
                <span><span class="block text-sm font-semibold text-slate-900">{{ $t }}</span><span class="block text-sm text-slate-600">{{ $d }}</span></span>
                <span class="ml-auto shrink-0 text-xs text-slate-500" x-show="result && result.suggested === '{{ $v }}'" x-cloak>Detected</span>
            </label>
        @endforeach
    </fieldset>
    @error('deployment_mode')<p class="field-error">{{ $message }}</p>@enderror
    <div class="rounded-xl border border-slate-200 p-4 dark:border-white/10">
        <div class="flex flex-wrap items-center gap-3">
            <button type="button" class="btn min-h-11" x-on:click="test()" :disabled="busy"><span x-text="busy ? 'Testing…' : 'Test connection'">Test connection</span></button>
            <span class="text-sm text-slate-600">Checks internet, the server clock, Wi-Fi sign-in pages and whether outsiders can reach this server.</span>
        </div>
        <p class="field-error mt-2" x-show="error" x-text="error" role="alert"></p>
        <ul class="mt-3 divide-y divide-slate-100 text-sm dark:divide-white/10" x-show="result" x-cloak aria-live="polite">
            <template x-for="c in (result ? result.checks : [])" :key="c.key">
                <li class="flex gap-3 py-2">
                    <span class="w-16 shrink-0 font-medium" :class="c.ok === true ? 'text-emerald-700' : (c.ok === false ? 'text-rose-700' : 'text-slate-500')" x-text="c.ok === true ? 'OK' : (c.ok === false ? 'Problem' : 'Skipped')"></span>
                    <span><span class="block text-slate-900" x-text="c.label"></span><span class="block text-slate-600" x-text="c.detail"></span></span>
                </li>
            </template>
        </ul>
        <div x-show="result && result.suggested !== mode" x-cloak class="mt-3 flex flex-wrap items-center gap-3 rounded-lg bg-amber-50 p-3 text-sm text-amber-900 dark:bg-amber-500/10 dark:text-amber-200">
            <span>The test suggests a different choice than the one selected.</span>
            <button type="button" class="btn btn-sm min-h-11" x-on:click="mode = result.suggested">Use the detected choice</button>
        </div>
    </div>
    <p class="text-xs text-slate-500">Changing this later never deletes data. Features that need more are paused and come back with their settings when you switch.</p>
</div>
