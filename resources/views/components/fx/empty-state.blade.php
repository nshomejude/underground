@props([
    'title',
    'icon' => 'folder-open',
])

<div {{ $attributes->merge(['class' => 'fx-empty']) }}>
    <span class="fx-empty__icon"><x-icon :name="$icon" class="fx-icon" /></span>
    <p class="fx-empty__title">{{ $title }}</p>
    @if (trim((string) $slot) !== '')
        <div class="fx-empty__text">{{ $slot }}</div>
    @endif
    @isset($actions)
        <div class="fx-cluster">{{ $actions }}</div>
    @endisset
</div>
