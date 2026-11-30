@props(['item'])
<a href="{{ $item['url'] }}" class="group card flex h-full items-start gap-4 p-5 transition-colors hover:border-slate-300">
    <div class="flex h-11 w-11 shrink-0 items-center justify-center rounded-md bg-slate-100 text-slate-600">
        <x-icon :name="$item['icon']" class="h-5 w-5" />
    </div>
    <div class="min-w-0">
        <div class="font-semibold text-slate-900">{{ $item['label'] }}</div>
        <div class="mt-0.5 text-sm text-slate-500">{{ $item['desc'] }}</div>
    </div>
</a>
