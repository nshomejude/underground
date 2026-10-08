@props(['title' => null, 'description' => null, 'schema' => []])

{{-- Public inner page shell (agent 3): the site layout plus the fx/pages stylesheet and the light .fx-pages scope. --}}
<x-layout :title="$title" :description="$description" :schema="$schema">
    @if (file_exists(public_path('build/manifest.json')) || file_exists(public_path('hot')))
        @vite('resources/css/fx/pages.css')
    @endif
    <div {{ $attributes->merge(['class' => 'fx-pages']) }}>
        {{ $slot }}
    </div>
</x-layout>
