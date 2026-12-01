<a href="{{ $i['url'] }}" data-nav-key="{{ $i['key'] ?? $i['label'] }}" title="{{ $i['label'] }}" class="group flex min-h-10 items-center gap-3 rounded-md px-3 py-2 text-sm transition {{ $i['active'] ? 'bg-slate-100 font-semibold text-slate-900 dark:bg-white/10 dark:text-slate-50' : 'text-slate-700 hover:bg-slate-100 hover:text-slate-900 dark:text-slate-300 dark:hover:bg-white/5 dark:hover:text-slate-50' }}" @if($i['active']) aria-current="page" @endif>
    <x-icon :name="$i['icon']" class="h-5 w-5 shrink-0 {{ $i['active'] ? 'text-brand-600 dark:text-brand-200' : 'text-slate-400 group-hover:text-slate-700 dark:group-hover:text-slate-200' }}" />
    <span class="truncate" :class="mini && 'lg:hidden'">{{ $i['label'] }}</span>
    @if($i['icon'] === 'message' && $unread)<span class="ml-auto h-2 w-2 rounded-full bg-rose-500"></span>@endif
    @if(! empty($i['badge']))<span class="ml-auto flex h-5 min-w-5 items-center justify-center rounded-full bg-slate-200 text-slate-700 px-1.5 text-[11px] font-semibold" :class="mini && 'lg:hidden'" title="{{ $i['badge'] }} need attention">{{ $i['badge'] > 9 ? '9+' : $i['badge'] }}</span>@endif
</a>
