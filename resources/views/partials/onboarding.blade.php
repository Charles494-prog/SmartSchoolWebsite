{{-- First-login checklist for this person's role. Progress and "hide" are remembered in their preferences. --}}
@php $u = auth()->user(); @endphp
@if(\App\Support\Onboarding::visible($u))
    @php $items = \App\Support\Onboarding::items($u); $done = collect($items)->where('done', true)->count(); @endphp
    <section class="card mb-8" aria-labelledby="onboarding-h" data-onboarding>
        <div class="flex flex-wrap items-start gap-3">
            <div class="min-w-0 flex-1">
                <h2 id="onboarding-h" class="h2">{{ __('onboarding.title') }}</h2>
                <p class="muted">{{ __('onboarding.progress', ['done' => $done, 'total' => count($items)]) }}</p>
            </div>
            <form method="post" action="{{ route('onboarding.dismiss') }}">@csrf
                <button class="btn btn-sm min-h-11">{{ __('onboarding.hide') }}</button>
            </form>
        </div>
        <div class="mt-4 h-2 overflow-hidden rounded-full bg-slate-100 dark:bg-white/10" role="progressbar" aria-valuemin="0" aria-valuemax="{{ count($items) }}" aria-valuenow="{{ $done }}"><div class="h-2 rounded-full bg-brand-600" style="width: {{ round($done / max(1, count($items)) * 100) }}%"></div></div>
        <ul class="mt-4 grid gap-2 sm:grid-cols-2">
            @foreach($items as $key => $it)
                <li class="flex items-center gap-2 rounded-xl p-2 ring-1 {{ $it['done'] ? 'ring-slate-100 dark:ring-white/5' : 'ring-slate-200 dark:ring-white/10' }}">
                    @if($it['done'])
                        <span class="flex h-7 w-7 shrink-0 items-center justify-center rounded-full bg-emerald-600 text-white"><x-icon name="check" class="h-4 w-4" /></span>
                        <span class="flex-1 text-sm text-slate-500 line-through">{{ $it['label'] }}</span>
                        <span class="sr-only">{{ __('onboarding.done') }}</span>
                    @elseif($it['inline'] === 'language')
                        <span class="h-7 w-7 shrink-0 rounded-full border-2 border-slate-300" aria-hidden="true"></span>
                        <span class="flex-1 text-sm font-medium text-slate-800 dark:text-slate-100" id="onb-lang">{{ $it['label'] }}</span>
                        <form method="post" action="{{ route('locale.update') }}" class="flex gap-1" role="group" aria-labelledby="onb-lang" data-onboarding-language>@csrf
                            @foreach(config('smartschool.locales') as $code => $name)
                                <button name="locale" value="{{ $code }}" lang="{{ $code }}" aria-pressed="{{ app()->getLocale() === $code ? 'true' : 'false' }}" class="btn btn-sm min-h-11 {{ app()->getLocale() === $code ? 'btn-primary' : '' }}">{{ $name }}</button>
                            @endforeach
                        </form>
                    @else
                        <a href="{{ route('onboarding.go', $key) }}" class="flex min-h-11 flex-1 items-center gap-2 text-sm font-medium text-slate-800 hover:text-brand-600 dark:text-slate-100">
                            <span class="h-7 w-7 shrink-0 rounded-full border-2 border-slate-300"></span>{{ $it['label'] }}
                        </a>
                        <form method="post" action="{{ route('onboarding.done', $key) }}">@csrf
                            <button class="btn btn-sm min-h-11" aria-label="{{ __('onboarding.mark_done') }}: {{ $it['label'] }}">{{ __('onboarding.mark_done') }}</button>
                        </form>
                    @endif
                </li>
            @endforeach
        </ul>
    </section>
@endif
