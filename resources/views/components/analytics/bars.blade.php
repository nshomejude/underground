@props(['buckets']) {{-- array<string, int|null> label => count; null counts are suppressed cells --}}

@php
    $items = [];
    foreach ($buckets as $label => $count) {
        $items[] = ['label' => (string) $label, 'count' => (int) $count];
    }
@endphp

@if ($items === [])
    <p class="text-xs text-muted">No data yet.</p>
@else
    <x-admin.bar-chart :items="$items" />
@endif
