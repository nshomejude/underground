@props([
    'status' => 'draft',
    'label' => null,
])

@php
    // Keys map onto the token file's status-and-workflow palette.
    $colors = [
        'submitted' => 'application-submitted',
        'under-review' => 'application-under-review',
        'pending' => 'application-under-review',
        'information-required' => 'information-required',
        'approved' => 'approved',
        'rejected' => 'rejected',
        'declined' => 'rejected',
        'draft' => 'draft',
        'active' => 'active-member',
        'expired' => 'expired-member',
        'pending-renewal' => 'pending-renewal',
        'suspended' => 'suspended-member',
        'withdrawn' => 'withdrawn-member',
    ];
    $key = str_replace('_', '-', strtolower((string) $status));
    $token = $colors[$key] ?? 'draft';
@endphp

<span {{ $attributes->merge(['class' => 'fx-status fx-status--'.$token]) }}>
    <span class="fx-status__dot" aria-hidden="true"></span>
    {{ $label ?? $slot }}
</span>
