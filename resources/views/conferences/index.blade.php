<x-layouts.app title="Parent conferences">
    <x-page-header title="Parent conferences" subtitle="Open times parents can book. Parents of students you teach see them in their portal; both of you get a reminder a day before." />

    <div class="grid gap-6 lg:grid-cols-5">
        <section class="card p-0 lg:col-span-3" aria-labelledby="times">
            <h2 id="times" class="h2 px-6 pt-5">Upcoming times</h2>
            <ul class="mt-2 divide-y divide-slate-100 dark:divide-white/10">
                @forelse($slots as $s)
                    <li class="flex flex-wrap items-center gap-3 px-6 py-3">
                        <div class="min-w-0 flex-1">
                            <div class="font-medium tabular-nums">{{ $s->when() }}</div>
                            <div class="text-xs text-slate-500">
                                @if($s->isBooked())
                                    {{ $s->parent?->name }} · about {{ $s->student?->full_name }}{{ $s->topic ? ' · '.$s->topic : '' }}
                                @else
                                    Open{{ $s->location ? ' · '.$s->location : '' }}
                                @endif
                            </div>
                        </div>
                        @if($s->isBooked())<span class="badge bg-green-100 text-green-800">Booked</span>@endif
                        <form method="post" action="{{ route('conferences.destroy', $s) }}" x-data data-confirm="{{ $s->isBooked() ? 'Cancel this booked conference? The parent will be told.' : 'Remove this open time?' }}" data-confirm-verb="{{ $s->isBooked() ? 'Cancel conference' : 'Remove time' }}">
                            @csrf @method('DELETE')
                            <button class="btn btn-sm min-h-11">{{ $s->isBooked() ? 'Cancel' : 'Remove' }}</button>
                        </form>
                    </li>
                @empty
                    <li class="px-6"><x-empty icon="calendar" :title="__('conferences.empty_title')" :text="__('conferences.empty_text')" /></li>
                @endforelse
            </ul>
            <div class="px-6 pb-4">{{ $slots->links() }}</div>
        </section>

        @php
            $dateVal = old('date', today()->addDay()->toDateString());
            $startVal = old('start', '15:00');
            $minVal = (int) old('minutes', 20);
            $countVal = (int) old('count', 4);
        @endphp
        {{-- Live preview: the exact times parents will see, with past times and class clashes flagged. The server re-checks everything. --}}
        <form method="post" action="{{ route('conferences.store') }}" class="card grid h-fit gap-3 lg:col-span-2" aria-labelledby="open"
              x-data="{
                  date: @js($dateVal), start: @js($startVal), minutes: @js($minVal), count: @js($countVal), classes: @js($classes), now: @js(now()->format('Y-m-d H:i')), clashLabel: @js(__('conferences.preview_clash')),
                  pad(n) { return String(n).padStart(2, '0') },
                  hm(t) { return this.pad(Math.floor(t / 60) % 24) + ':' + this.pad(t % 60) },
                  ampm(t) { const h = Math.floor(t / 60) % 24, m = t % 60; return ((h % 12) || 12) + ':' + this.pad(m) + (h < 12 ? ' AM' : ' PM') },
                  get slots() {
                      if (!/^\d{4}-\d{2}-\d{2}$/.test(this.date) || !/^\d{2}:\d{2}/.test(this.start)) return [];
                      const [h, m] = this.start.split(':').map(Number), len = Number(this.minutes), n = Math.min(Math.max(Number(this.count) || 0, 0), 20);
                      const dow = ((new Date(this.date + 'T00:00:00').getDay() + 6) % 7) + 1;
                      return Array.from({ length: n }, (_, i) => {
                          const s = h * 60 + m + len * i, e = s + len;
                          const clash = this.classes.find(c => c.day === dow && c.from < this.hm(e) && c.to > this.hm(s));
                          return { label: this.ampm(s) + ' – ' + this.ampm(e), past: (this.date + ' ' + this.hm(s)) < this.now || s >= 1440, clash: clash ? clash.subject : null };
                      });
                  },
                  get problems() { return this.slots.some(x => x.past || x.clash) }
              }">
            @csrf
            <h2 id="open" class="h2">{{ __('conferences.open_times') }}</h2>
            <x-field name="date" :label="__('conferences.date')" type="date" :value="$dateVal" :min="today()->toDateString()" required x-model="date" />
            <x-field name="start" :label="__('conferences.starts_at')" type="time" :value="$startVal" required x-model="start" />
            <div class="grid grid-cols-2 gap-3">
                <x-field name="minutes" :label="__('conferences.each_lasts')" type="select" :options="[10 => __('conferences.minutes', ['n' => 10]), 15 => __('conferences.minutes', ['n' => 15]), 20 => __('conferences.minutes', ['n' => 20]), 30 => __('conferences.minutes', ['n' => 30]), 45 => __('conferences.minutes', ['n' => 45]), 60 => __('conferences.one_hour')]" :value="$minVal" required x-model.number="minutes" />
                <x-field name="count" :label="__('conferences.how_many')" type="number" :value="$countVal" min="1" max="20" required x-model.number="count" />
            </div>
            <x-field name="location" :label="__('conferences.where')" :placeholder="__('conferences.where_hint')" />
            <div class="rounded-md bg-slate-50 p-3 dark:bg-white/5" aria-live="polite">
                <p class="text-sm font-semibold text-slate-900 dark:text-white">{{ __('conferences.preview') }}</p>
                <p class="text-xs text-slate-500" x-show="slots.length">{{ __('conferences.preview_hint') }}</p>
                <p class="text-xs text-slate-500" x-show="!slots.length">{{ __('conferences.preview_empty') }}</p>
                <ul class="mt-2 grid gap-1 text-sm tabular-nums">
                    <template x-for="(s, i) in slots" :key="i">
                        <li class="flex flex-wrap items-center justify-between gap-2">
                            <span x-text="s.label" :class="(s.past || s.clash) && 'text-red-700 dark:text-red-300'"></span>
                            <span class="text-xs text-red-700 dark:text-red-300" x-show="s.past">{{ __('conferences.preview_past') }}</span>
                            <span class="text-xs text-red-700 dark:text-red-300" x-show="s.clash" x-text="clashLabel + ': ' + s.clash"></span>
                        </li>
                    </template>
                </ul>
            </div>
            <div><button class="btn btn-primary min-h-11" :disabled="!slots.length || problems">{{ __('conferences.open_times') }}</button></div>
        </form>
    </div>
</x-layouts.app>
