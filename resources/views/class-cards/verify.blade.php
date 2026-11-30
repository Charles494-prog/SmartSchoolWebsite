<x-layouts.guest title="Check a certificate">
    <div class="mx-auto max-w-lg py-10">
        <h1 class="text-2xl font-bold">Check a certificate</h1>
        <p class="mt-1 text-slate-600">Type the serial printed on the certificate, or scan its QR code.</p>
        <form method="get" action="{{ route('certificates.verify') }}" class="mt-5 flex flex-col gap-2 sm:flex-row sm:items-end">
            <x-field name="serial" label="Serial" :value="$serial" placeholder="EC-XXXX-XXXX" class="flex-1" autocomplete="off" />
            <button class="btn btn-primary min-h-11">Check</button>
        </form>
        @if($serial !== '')
            @if($cert && $cert->isValid())
                <div class="mt-6 rounded-2xl border border-emerald-200 bg-emerald-50 p-5" role="status">
                    <p class="flex items-center gap-2 font-semibold text-emerald-800"><x-icon name="check-circle" class="h-5 w-5" /> Valid certificate</p>
                    <p class="mt-2">{{ \App\Services\ClassCards::publicName($cert->student) }} completed <b>{{ $cert->classSubject->subject->name }}</b> on {{ $cert->issued_at->format('M j, Y') }}.</p>
                </div>
            @elseif($cert)
                <div class="mt-6 rounded-2xl border border-rose-200 bg-rose-50 p-5 text-rose-800" role="alert">This certificate was revoked on {{ $cert->revoked_at->format('M j, Y') }} and is not valid.</div>
            @else
                <div class="mt-6 rounded-2xl border border-rose-200 bg-rose-50 p-5 text-rose-800" role="alert">No certificate has this serial. Check the spelling.</div>
            @endif
        @endif
    </div>
</x-layouts.guest>
