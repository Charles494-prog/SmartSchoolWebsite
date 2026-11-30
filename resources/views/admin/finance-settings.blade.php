<x-layouts.app title="Finance settings">
    <x-page-header title="Finance settings" subtitle="How discounts combine, and whether families pick their own payment plan." />

    <form method="post" action="{{ route('finance-settings.update') }}" class="max-w-3xl space-y-6" x-data="{ busy: false }" x-on:submit="busy = true">
        @csrf

        <section class="card">
            <h2 class="h2">Discount policy</h2>
            <p class="muted mt-1">Applied whenever an account is assessed or reassessed.</p>
            <fieldset class="mt-4 space-y-2">
                <legend class="label">When a student has more than one discount</legend>
                @foreach(\App\Services\DiscountPolicy::MODES as $v => $l)
                    <label class="flex min-h-11 cursor-pointer items-center gap-3 rounded-md border border-slate-200 p-3 dark:border-white/10">
                        <input type="radio" name="discount_stacking" value="{{ $v }}" @checked($mode === $v)>
                        <span>{{ $l }}</span>
                    </label>
                @endforeach
            </fieldset>
            <div class="mt-4">
                <x-toggle name="discount_scholarship_stacks" label="A scholarship can join the biggest discount" help="Only matters when just the biggest discount applies." :checked="$scholarshipsStack" />
            </div>
            <label for="cap" class="label mt-4">Most that discounts may take off, in percent of total fees</label>
            <input id="cap" type="number" name="discount_cap_percent" min="0" max="100" step="1" value="{{ old('discount_cap_percent', (int) $cap) }}" class="input min-h-11 max-w-[8rem]" required>
            @error('discount_cap_percent')<p class="mt-1 text-sm text-rose-700">{{ $message }}</p>@enderror
        </section>

        <section class="card">
            <h2 class="h2">Payment plan</h2>
            <x-toggle name="plan_choice_by_family" label="Families choose the payment plan on first sign-in" help="Asked once, before any payment. Afterwards only the cashier or an administrator can change it." :checked="$planChoice" />
        </section>

        <button class="btn btn-primary min-h-11" x-bind:disabled="busy"><span x-show="!busy">Save</span><span x-show="busy" x-cloak>Saving…</span></button>
    </form>
</x-layouts.app>
