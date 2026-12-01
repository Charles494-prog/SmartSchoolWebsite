@php $things = \Illuminate\Support\Str::plural($r['singular']); @endphp
<x-layouts.app :title="$r['title']">
    <x-page-header :title="$r['title']"><a href="{{ route('crud.create', $slug) }}" class="btn btn-primary min-h-11"><x-icon name="plus" class="h-4 w-4" /> {{ __('crud.add', ['thing' => $r['singular']]) }}</a></x-page-header>
    @isset($r['help'])<p class="mb-4 rounded-xl bg-brand-50 px-4 py-3 text-sm text-brand-900">{{ $r['help'] }}</p>@endisset
    @isset($r['panel'])@include($r['panel'])@endisset
    <x-filters :search="__('crud.search')" :filters="collect($r['filters'] ?? [])->map(fn ($f) => ['label' => $f['label'], 'options' => $f['options']()])->all()" />

    @php $pageIds = $rows->pluck('id')->values(); @endphp
    <div x-data="{ sel: [], ids: @js($pageIds), busy: false,
                   get all() { return this.ids.length > 0 && this.sel.length === this.ids.length },
                   toggleAll() { this.sel = this.all ? [] : [...this.ids] } }">

        {{-- Selection bar --}}
        <div x-show="sel.length" x-cloak x-transition.opacity.duration.200ms
             class="sticky top-20 z-20 mb-3 flex flex-wrap items-center gap-3 rounded-2xl bg-slate-900 px-4 py-2.5 text-sm text-white shadow-lg dark:bg-slate-800">
            <span class="font-medium"><span x-text="sel.length"></span> {{ __('crud.selected') }}</span>
            <button type="button" class="min-h-11 rounded-lg px-3 text-slate-300 hover:bg-white/10 hover:text-white" x-on:click="sel = []">{{ __('crud.clear') }}</button>
            <form method="post" action="{{ route('crud.bulk-destroy', $slug) }}" class="ml-auto"
                  x-on:submit="confirmEvent($event, { body: @js(__('crud.delete_many_body_js', ['things' => $things]).' ').replace('{count}', sel.length) + @js(\App\Support\Trash::typeFor($r['model']) ? __('crud.restore_many') : __('crud.cannot_undo_audit')), verb: @js(__('crud.delete_many_verb', ['things' => $things])) }) && (busy = true)">
                @csrf
                <template x-for="id in sel" :key="id"><input type="hidden" name="ids[]" :value="id"></template>
                <button class="btn btn-danger min-h-11" :disabled="busy"><x-icon name="trash" class="h-4 w-4" /> <span x-text="busy ? @js(__('crud.deleting')) : @js(__('crud.delete_selected'))">{{ __('crud.delete_selected') }}</span></button>
            </form>
        </div>

        <div class="card overflow-x-auto p-0">
            <table class="table">
                <thead><tr>
                    <th class="w-12">
                        @if($rows->count())
                            <input type="checkbox" class="h-4 w-4 cursor-pointer rounded" :checked="all" :indeterminate="sel.length > 0 && !all" x-on:change="toggleAll()" aria-label="{{ __('crud.select_all') }}">
                        @endif
                    </th>
                    @foreach($r['columns'] as $c => $label)<th>{{ $label }}</th>@endforeach<th class="w-28"><span class="sr-only">{{ __('crud.actions') }}</span></th>
                </tr></thead>
                <tbody>
                @forelse($rows as $row)
                    <tr :class="sel.includes({{ $row->id }}) && 'bg-brand-50/60 dark:bg-white/5'">
                        <td class="w-12"><input type="checkbox" class="h-4 w-4 cursor-pointer rounded" value="{{ $row->id }}" x-model.number="sel" aria-label="{{ __('crud.select_row') }}"></td>
                        @foreach($r['columns'] as $c => $label)
                            @php $v = data_get($row, $c); @endphp
                            <td>
                                @if(is_bool($v)){{ $v ? __('crud.yes') : __('crud.no') }}
                                @elseif($v instanceof \Carbon\CarbonInterface){{ $v->format(str_contains($c, '_at') ? 'M j, Y g:i A' : 'M j, Y') }}
                                @elseif($c === 'role'){{ \App\Support\Role::label($v) }}
                                @elseif(is_float($v) || in_array($c, ['amount', 'monthly_salary'])){{ number_format((float) $v, 2) }}
                                @else{{ \Illuminate\Support\Str::limit((string) $v, 60) }}@endif
                            </td>
                        @endforeach
                        <td class="whitespace-nowrap text-right">
                            <div class="inline-flex items-center gap-1">
                                <a href="{{ route('crud.edit', [$slug, $row->id]) }}" class="flex h-10 w-10 items-center justify-center rounded-lg text-slate-500 hover:bg-slate-100 hover:text-brand-600" title="{{ __('crud.edit') }}" aria-label="{{ __('crud.edit') }}"><x-icon name="pencil" class="h-4 w-4" /></a>
                                @if($slug === 'users' && auth()->id() !== $row->id)<a href="{{ route('accounts.show', $row) }}" class="flex h-10 w-10 items-center justify-center rounded-lg text-slate-500 hover:bg-slate-100 hover:text-brand-600" title="{{ __('crud.account_access') }}" aria-label="{{ __('crud.account_access') }}"><x-icon name="key" class="h-4 w-4" /></a>@endif
                                <form method="post" action="{{ route('crud.destroy', [$slug, $row->id]) }}" data-confirm="{{ __('crud.delete_one_body', ['thing' => $r['singular']]) }} {{ \App\Support\Trash::typeFor($r['model']) ? __('crud.restore_one') : __('crud.cannot_undo') }}" data-confirm-verb="{{ __('crud.delete_one_verb', ['thing' => $r['singular']]) }}">
                                    @csrf @method('delete')
                                    <button class="flex h-10 w-10 items-center justify-center rounded-lg text-slate-500 hover:bg-rose-50 hover:text-rose-600" title="{{ __('crud.delete') }}" aria-label="{{ __('crud.delete') }}"><x-icon name="trash" class="h-4 w-4" /></button>
                                </form>
                            </div>
                        </td>
                    </tr>
                @empty
                    <tr><td colspan="99">
                        @if(request()->filled('q') || collect(array_keys($r['filters'] ?? []))->contains(fn ($k) => request()->filled($k)))
                            <x-empty icon="search" :title="__('crud.no_match_title')" :text="__('crud.no_match_text')"><a href="{{ route('crud.index', $slug) }}" class="btn min-h-11">{{ __('crud.clear_search') }}</a></x-empty>
                        @else
                            <x-empty :icon="$r['icon'] ?? 'sparkles'" :title="__('crud.none_yet', ['things' => $things])" :text="$r['empty'] ?? null"
                                     :action="__('crud.add', ['thing' => $r['singular']])" :href="route('crud.create', $slug)" :steps="$r['steps'] ?? []" />
                        @endif
                    </td></tr>
                @endforelse
                </tbody>
            </table>
        </div>
    </div>
    <div class="mt-4">{{ $rows->links() }}</div>
</x-layouts.app>
