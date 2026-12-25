@props(['steps'])
<ol {{ $attributes->merge(['class' => 'space-y-4']) }}>
    @foreach($steps as $step)
        <li class="flex gap-3">
            <span class="flex h-8 w-8 shrink-0 items-center justify-center rounded-full bg-brand-600 text-sm font-bold text-white dark:text-slate-950" aria-hidden="true">{{ $loop->iteration }}</span>
            <span class="pt-1 text-base leading-snug text-slate-800 dark:text-slate-200">{{ $step }}</span>
        </li>
    @endforeach
</ol>
