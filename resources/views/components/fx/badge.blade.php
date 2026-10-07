@props([
    'tone' => 'brand',
    'icon' => null,
    'solid' => false,
])

<span {{ $attributes->merge(['class' => 'fx-badge fx-badge--'.$tone.($solid ? ' fx-badge--solid' : '')]) }}>
    @if ($icon)<x-icon :name="$icon" class="fx-icon" />@endif
    {{ $slot }}
</span>
