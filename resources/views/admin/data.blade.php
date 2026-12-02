<x-layouts.app title="Data and backups">
    <x-page-header title="Data and backups" subtitle="How long E-Skwela keeps backups, messages and the activity log. Old copies are removed each night." />

    <form method="post" action="{{ route('data-settings.update') }}" class="card max-w-3xl space-y-6" x-data="{ busy: false }" x-on:submit="busy = true">
        @csrf
        @include('setup.partials.data')
        <button class="btn btn-primary min-h-11" :disabled="busy"><span x-text="busy ? 'Saving…' : 'Save'">Save</span></button>
    </form>
    <a href="{{ route('data-migrate.index') }}" class="btn min-h-11 mt-6 inline-flex">{{ __('migrate.title') }}</a>
    @if(auth()->user()?->isSuperadmin())
        <a href="{{ route('retention.edit') }}" class="btn min-h-11 mt-6 inline-flex">{{ __('retention.title') }}</a>
    @endif
</x-layouts.app>
