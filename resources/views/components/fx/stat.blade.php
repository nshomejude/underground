@props([
    'value',
    'label',
    'icon' => null,
    'onDark' => false,
])

<div {{ $attributes->merge(['class' => 'fx-stat'.($onDark ? ' fx-stat--on-dark' : '')]) }}>
    @if ($icon)
        <x-icon :name="$icon" class="fx-stat__icon" />
    @endif
    <div>
        <div class="fx-stat__value">{{ $value }}</div>
        <div class="fx-stat__label">{{ $label }}</div>
    </div>
</div>
