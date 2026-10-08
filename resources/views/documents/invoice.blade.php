{{-- Shared printable invoice / receipt on FECAPME letterhead.
     $kind (label), $isReceipt, $number, $issuedAt (Carbon), $billedTo (?string), $memberId (?),
     $lines (list of [description, amount_minor]), $currency, $meta (label => value), $back (?url). --}}
@php
    $total = array_sum(array_map(fn ($l) => (int) $l[1], $lines));
    $fmt = fn (int $v) => \Shared\Money\Money::format($v, $currency);
@endphp
<x-fx.document :title="$kind.' '.$number" :back="$back">
    <div style="display:flex;justify-content:space-between;gap:16px;align-items:flex-start;flex-wrap:wrap">
        <div>
            <p class="fx-documents-eyebrow">{{ $kind }}</p>
            <h1 class="fx-documents-title">{{ __('documents.invoice.number') }} {{ $number }}</h1>
            <p class="fx-documents-muted">{{ __('documents.issued_on', ['date' => $issuedAt->format('d/m/Y')]) }}</p>
        </div>
        @if (! empty($billedTo) || ! empty($memberId))
            <div style="text-align:right">
                <p class="fx-documents-eyebrow">{{ __('documents.invoice.billed_to') }}</p>
                @if (! empty($billedTo))<b>{{ $billedTo }}</b><br>@endif
                @if (! empty($memberId))<span class="fx-documents-muted">{{ __('documents.invoice.member_id') }} {{ $memberId }}</span>@endif
            </div>
        @endif
    </div>

    @if (! empty($meta))
        <dl class="fx-documents-meta">
            @foreach ($meta as $label => $value)
                <div><dt>{{ $label }}</dt><dd>{{ $value }}</dd></div>
            @endforeach
        </dl>
    @endif

    <table class="fx-documents-table">
        <thead><tr><th>{{ __('documents.invoice.description') }}</th><th class="n">{{ __('documents.invoice.amount') }}</th></tr></thead>
        <tbody>
            @foreach ($lines as $line)
                <tr><td>{{ $line[0] }}</td><td class="n">{{ $fmt((int) $line[1]) }}</td></tr>
            @endforeach
            <tr class="tot"><td>{{ __('documents.invoice.total') }}</td><td class="n">{{ $fmt($total) }}</td></tr>
        </tbody>
    </table>
    <p class="fx-documents-muted">{{ __('documents.invoice.currency_note', ['currency' => $currency === 'XAF' ? 'FCFA' : $currency]) }}</p>

    <div class="fx-documents-sign">
        @if ($isReceipt)
            <span class="fx-documents-stamp">{{ __('documents.invoice.paid_stamp') }}</span>
        @endif
        <x-seal size="sm" variant="green" :alt="__('documents.seal_alt')" />
    </div>
    <p class="fx-documents-muted" style="text-align:right">{{ __('documents.invoice.thanks') }}</p>
</x-fx.document>
