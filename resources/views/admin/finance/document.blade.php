@php
    $isInvoice = $document->kind === 'invoice';
    $kind = $isInvoice ? __('documents.invoice.invoice') : __('documents.invoice.receipt');
@endphp
@include('documents.invoice', [
    'kind' => $kind,
    'isReceipt' => ! $isInvoice,
    'number' => $document->number,
    'issuedAt' => \Illuminate\Support\Carbon::parse($document->issued_at),
    'billedTo' => null,
    'memberId' => $document->member_id,
    'lines' => [[$document->description, (int) $document->amount_minor]],
    'currency' => $document->currency,
    'meta' => [__('documents.invoice.reference') => $document->source_type.' / '.$document->source_id],
    'back' => null,
])
