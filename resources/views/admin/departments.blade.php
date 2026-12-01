<x-layouts.app :title="__('departments.title')">
    <x-page-header :title="__('departments.title')" />
    <div class="card max-w-4xl">
        @include('partials.departments-editor')
    </div>
</x-layouts.app>
