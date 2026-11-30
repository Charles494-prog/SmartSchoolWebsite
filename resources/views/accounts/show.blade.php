<x-layouts.app title="Account access">
    <x-page-header title="Account access" :subtitle="$account->name" />
    <div class="max-w-xl">
        @include('accounts._panel', ['account' => $account])
    </div>
</x-layouts.app>
