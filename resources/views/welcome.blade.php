<x-layout :title="__('home.title')" :description="__('home.meta_description')">
    @if (file_exists(public_path('build/manifest.json')) || file_exists(public_path('hot')))
        @vite('resources/css/fx/home.css')
    @endif

    <div class="fx-home">
        @include('home.hero')
        @include('home.stats')
        @include('home.missions')
        @include('home.services')
        @include('home.benefits')
        @include('home.directory')
        @include('home.programmes')
    </div>
</x-layout>
