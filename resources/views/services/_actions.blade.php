{{-- Step buttons for one request. $r, $url (form action), $actions (list of action keys this person may do now). Each asks before it acts. --}}
@php $plain = array_values(array_diff($actions, ['send_back', 'decline'])); $withReason = array_values(array_intersect($actions, ['send_back', 'decline'])); @endphp
@if($actions)
    <div class="mt-4 flex flex-wrap items-start gap-2 border-t border-slate-100 pt-4 dark:border-slate-800" x-data="{ why: null }">
        @foreach($plain as $i => $a)
            <form method="post" action="{{ $url }}" x-show="!why" x-on:submit="if (!confirm(@js(__('requests.confirm.'.$a)))) $event.preventDefault()">@csrf
                <input type="hidden" name="action" value="{{ $a }}">
                <button class="btn min-h-11 {{ $i === 0 ? 'btn-primary' : '' }}">{{ __('requests.action.'.$a) }}</button>
            </form>
        @endforeach
        @foreach($withReason as $a)
            <button type="button" class="btn min-h-11 {{ $a === 'decline' ? 'text-rose-700 dark:text-rose-300' : '' }}" x-show="!why" x-on:click="why = '{{ $a }}'">{{ __('requests.action.'.$a) }}…</button>
            <form method="post" action="{{ $url }}" class="flex w-full flex-wrap items-end gap-2" x-show="why === '{{ $a }}'" x-cloak
                  x-on:submit="if (!confirm(@js(__('requests.confirm.'.$a)))) $event.preventDefault()">@csrf
                <input type="hidden" name="action" value="{{ $a }}">
                <label class="min-w-0 flex-1 basis-60 text-sm" for="why-{{ $a }}-{{ $r->id }}">{{ __('requests.action.reason') }}
                    <input id="why-{{ $a }}-{{ $r->id }}" name="note" maxlength="255" class="input mt-1 min-h-11 w-full" x-bind:required="why === '{{ $a }}'"></label>
                <button class="btn min-h-11 {{ $a === 'decline' ? 'text-rose-700 dark:text-rose-300' : 'btn-primary' }}">{{ __('requests.action.'.$a) }}</button>
                <button type="button" class="btn min-h-11" x-on:click="why = null">{{ __('requests.action.cancel') }}</button>
            </form>
        @endforeach
    </div>
@endif
