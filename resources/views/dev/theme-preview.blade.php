<!DOCTYPE html>
<html lang="en" class="h-full bg-slate-50 dark:bg-slate-950" x-data="{ dark: false, body: 'atkinson' }" :class="{ dark }">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="robots" content="noindex">
    <title>Theme preview · dev</title>
    @vite(['resources/css/app.css', 'resources/js/app.js'])
    <style nonce="{{ \Illuminate\Support\Facades\Vite::cspNonce() }}">
        @font-face { font-family: 'Figtree'; font-weight: 400; font-display: swap; src: url('/fonts/figtree-400-latin.woff2') format('woff2'); }
        @font-face { font-family: 'Figtree'; font-weight: 600; font-display: swap; src: url('/fonts/figtree-600-latin.woff2') format('woff2'); }
        @font-face { font-family: 'Figtree'; font-weight: 700 800; font-display: swap; src: url('/fonts/figtree-700-latin.woff2') format('woff2'); }
        @font-face { font-family: 'Plus Jakarta Sans'; font-weight: 400; font-display: swap; src: url('/fonts/plus-jakarta-sans-400-latin.woff2') format('woff2'); }
        @font-face { font-family: 'Plus Jakarta Sans'; font-weight: 600; font-display: swap; src: url('/fonts/plus-jakarta-sans-600-latin.woff2') format('woff2'); }
        @font-face { font-family: 'Plus Jakarta Sans'; font-weight: 700 800; font-display: swap; src: url('/fonts/plus-jakarta-sans-700-latin.woff2') format('woff2'); }
        @font-face { font-family: 'Bricolage Grotesque'; font-weight: 600; font-display: swap; src: url('/fonts/bricolage-grotesque-600-latin.woff2') format('woff2'); }
        @font-face { font-family: 'Bricolage Grotesque'; font-weight: 700 800; font-display: swap; src: url('/fonts/bricolage-grotesque-700-latin.woff2') format('woff2'); }
        @font-face { font-family: 'Bitter'; font-weight: 400 800; font-display: swap; src: url('/fonts/bitter-latin.woff2') format('woff2'); }
        .dir h1, .dir h2, .dir h3, .dir .stat-value { font-family: var(--heading), ui-sans-serif, system-ui, sans-serif; letter-spacing: -.015em; }
        .dir { font-family: var(--body), ui-sans-serif, system-ui, sans-serif; }
        .dir[data-body='atkinson'] { --body: 'Atkinson Hyperlegible'; }
        @foreach($directions as $key => $d)
        .dir-{{ $key }} { --heading: '{{ $d['heading'] }}'; }
        .dir-{{ $key }}[data-body='same'] { --body: {{ $d['heading'] === 'Bricolage Grotesque' ? "'Figtree'" : "'".$d['heading']."'" }}; }
        @endforeach
    </style>
</head>
<body class="min-h-full text-slate-800 antialiased dark:text-slate-200">
<div class="mx-auto max-w-7xl px-4 py-8 sm:px-6">
    <header class="flex flex-wrap items-end justify-between gap-4">
        <div>
            <p class="text-xs font-semibold text-slate-500">Developer preview, not visible to schools</p>
            <h1 class="text-2xl font-bold text-slate-900">Pick a type direction</h1>
            <p class="mt-1 max-w-2xl text-sm text-slate-600">Same real components in each heading font. Numbers use tabular figures with plain zeros. Fonts are self-hosted.</p>
        </div>
        <div class="flex flex-wrap gap-2">
            <div class="flex rounded-lg bg-slate-100 p-1 dark:bg-white/10" role="group" aria-label="Body font">
                <button type="button" class="min-h-11 rounded-md px-3 text-sm" :class="body === 'atkinson' && 'bg-white font-semibold shadow-sm dark:bg-slate-800'" :aria-pressed="body === 'atkinson'" x-on:click="body = 'atkinson'">Body: Atkinson Hyperlegible</button>
                <button type="button" class="min-h-11 rounded-md px-3 text-sm" :class="body === 'same' && 'bg-white font-semibold shadow-sm dark:bg-slate-800'" :aria-pressed="body === 'same'" x-on:click="body = 'same'">Body: same family</button>
            </div>
            <button type="button" class="btn" x-on:click="dark = !dark" :aria-pressed="dark"><x-icon name="monitor" class="h-4 w-4" /> Dark mode</button>
        </div>
    </header>

    <div class="mt-8 grid gap-6 lg:grid-cols-3">
        @foreach($directions as $key => $d)
            <section class="dir dir-{{ $key }} rounded-2xl bg-white p-5 shadow-sm ring-1 ring-slate-200 dark:bg-slate-900 dark:ring-white/10" :data-body="body" aria-labelledby="dir-{{ $key }}">
                <p class="text-xs font-semibold text-brand-700 dark:text-brand-200">Direction {{ strtoupper($key) }}</p>
                <h2 id="dir-{{ $key }}" class="text-xl font-bold text-slate-900">{{ $d['name'] }}</h2>
                <p class="mt-1 text-sm text-slate-600">{{ $d['note'] }}</p>

                <div class="mt-5 border-t border-slate-100 pt-5 dark:border-white/10">
                    <h3 class="text-lg font-semibold text-slate-900">Grade 7 – Sampaguita</h3>
                    <p class="text-sm text-slate-500">Adviser: Ma. Clara Reyes · S.Y. 2026–2027</p>
                </div>

                <div class="mt-4 grid grid-cols-3 gap-2">
                    @foreach([['Students', '40'], ['Present', '38'], ['Balance', '₱10,800.00']] as [$l, $v])
                        <div class="rounded-xl bg-slate-50 p-3 dark:bg-white/5">
                            <div class="text-xs text-slate-500">{{ $l }}</div>
                            <div class="stat-value text-lg font-bold text-slate-900">{{ $v }}</div>
                        </div>
                    @endforeach
                </div>

                <table class="table mt-4 w-full text-sm">
                    <thead><tr class="text-left text-xs text-slate-500"><th class="py-1">Learner</th><th class="py-1 text-right">Q1</th><th class="py-1 text-right">Q2</th><th class="py-1 text-right">Final</th></tr></thead>
                    <tbody>
                        @foreach([['Dela Cruz, Juan', '90', '88', '89.00'], ['Santos, Ana', '100', '96', '98.00'], ['Reyes, Paolo', '70', '80', '75.00']] as $r)
                            <tr class="border-t border-slate-100 dark:border-white/10"><td class="py-1.5">{{ $r[0] }}</td><td class="text-right">{{ $r[1] }}</td><td class="text-right">{{ $r[2] }}</td><td class="text-right font-semibold">{{ $r[3] }}</td></tr>
                        @endforeach
                    </tbody>
                </table>

                <div class="mt-4">
                    <label class="label" for="lrn-{{ $key }}">LRN</label>
                    <input id="lrn-{{ $key }}" class="input border-red-500" value="10820300001" aria-invalid="true" aria-describedby="lrn-{{ $key }}-err">
                    <p class="field-error" id="lrn-{{ $key }}-err">The LRN must be 12 digits.</p>
                </div>

                <div class="mt-4 flex flex-wrap gap-2">
                    <button type="button" class="btn btn-primary">Save changes</button>
                    <button type="button" class="btn">Cancel</button>
                    <button type="button" class="btn btn-danger" x-on:click="confirmDialog({ body: 'Delete this section? This cannot be undone.', verb: 'Delete section' })">Delete section</button>
                </div>
                <button type="button" class="mt-2 min-h-11 text-sm font-semibold text-brand-700 underline dark:text-brand-200" x-on:click="feedback.success('Saved.')">Show success message</button>

                <p class="mt-4 rounded-xl bg-slate-50 p-3 text-sm text-slate-600 dark:bg-white/5">0123456789 · 10:00 AM · Nov 25, 2026 · OR No. 000108</p>
            </section>
        @endforeach
    </div>
</div>
<x-feedback />
</body>
</html>
