{{-- Verification RESULT fragment shared by certificate / voucher / card verification.
     The /verify page shell (agent 4) wraps this. Colours: verification_states tokens.
     Props: state (verified|valid|invalid|revoked|expired|unknown|not_found), title?, message?,
     reference?, holder?, issued?, validUntil?, details (label => value), checkedAt?, seal (bool). --}}
@props([
    'state' => 'unknown',
    'title' => null,
    'message' => null,
    'reference' => null,
    'holder' => null,
    'issued' => null,
    'validUntil' => null,
    'details' => [],
    'checkedAt' => null,
    'seal' => true,
])
@php
    $aliases = ['valid' => 'verified', 'active' => 'verified', 'notfound' => 'not_found', 'not-found' => 'not_found'];
    $state = $aliases[$state] ?? $state;
    $state = in_array($state, ['verified', 'invalid', 'revoked', 'expired', 'unknown', 'not_found'], true) ? $state : 'unknown';
    $icons = [
        'verified' => '<path d="M12 2l7 3v6c0 5-3.5 9-7 11-3.5-2-7-6-7-11V5z"/><path d="M8.5 12l2.5 2.5 4.5-5"/>',
        'invalid' => '<circle cx="12" cy="12" r="9"/><path d="M9 9l6 6M15 9l-6 6"/>',
        'revoked' => '<circle cx="12" cy="12" r="9"/><path d="M5.6 5.6l12.8 12.8"/>',
        'expired' => '<circle cx="12" cy="12" r="9"/><path d="M12 7v5l3 2"/>',
        'unknown' => '<circle cx="12" cy="12" r="9"/><path d="M9.5 9a2.5 2.5 0 1 1 3.5 2.3c-.6.3-1 .9-1 1.6V14"/><path d="M12 17h.01"/>',
        'not_found' => '<circle cx="11" cy="11" r="7"/><path d="M20 20l-4-4M8.5 8.5l5 5M13.5 8.5l-5 5"/>',
    ];
    $rows = array_filter(array_merge([
        __('documents.verification.reference') => $reference,
        __('documents.verification.holder') => $holder,
        __('documents.verification.issued') => $issued,
        __('documents.verification.valid_until') => $validUntil,
    ], $details), fn ($v) => $v !== null && $v !== '');
@endphp
<section {{ $attributes->merge(['class' => 'fx-documents-vr fx-documents-vr--'.str_replace('_', '-', $state)]) }} role="status" aria-live="polite" data-state="{{ $state }}">
    <div class="fx-documents-vr__head">
        <span class="fx-documents-vr__icon" aria-hidden="true">
            <svg viewBox="0 0 24 24" width="28" height="28" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round">{!! $icons[$state] !!}</svg>
        </span>
        <div class="fx-documents-vr__titles">
            <h2 class="fx-documents-vr__title">{{ $title ?? __('documents.verification.'.$state) }}</h2>
            <p class="fx-documents-vr__text">{{ $message ?? __('documents.verification.'.$state.'_text') }}</p>
        </div>
        @if ($seal && $state === 'verified')
            <x-seal size="xs" class="fx-documents-vr__seal" :alt="__('documents.seal_alt')" />
        @endif
    </div>

    @if (count($rows) > 0)
        <dl class="fx-documents-vr__rows">
            @foreach ($rows as $label => $value)
                <div><dt>{{ $label }}</dt><dd>{{ $value }}</dd></div>
            @endforeach
        </dl>
    @endif

    {{ $slot }}

    @if ($checkedAt)
        <p class="fx-documents-vr__checked">{{ __('documents.verification.checked_at', ['date' => $checkedAt]) }}</p>
    @endif
</section>
