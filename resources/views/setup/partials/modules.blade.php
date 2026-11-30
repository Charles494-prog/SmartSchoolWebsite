{{-- Section 1.2: optional modules. Needs $modules, $on, $type. --}}
<div class="space-y-3">
    <ul class="divide-y divide-slate-200 rounded-xl border border-slate-200 dark:divide-white/10 dark:border-white/10">
        @foreach($modules as $key => [$label, $desc])
            <li>
                <label class="flex min-h-14 cursor-pointer items-center gap-4 px-4 py-3">
                    <input type="checkbox" name="modules[]" value="{{ $key }}" @checked(in_array($key, $on, true)) class="h-5 w-5 rounded border-slate-300 text-brand-600">
                    <span class="min-w-0 flex-1"><span class="block text-sm font-semibold text-slate-900">{{ $label }}</span><span class="block text-sm text-slate-600">{{ $desc }}</span></span>
                    @if(in_array($key, $recommended, true))<span class="text-xs text-slate-500">Recommended</span>@endif
                </label>
            </li>
        @endforeach
    </ul>
    <input type="hidden" name="modules_present" value="1">
    <p class="text-xs text-slate-500">A module that is off disappears from menus, search and dashboards. Its records are kept and come back when you turn it on again.</p>
</div>
