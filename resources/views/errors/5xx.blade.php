@php
    $reference = strtoupper(bin2hex(random_bytes(4)));
@endphp
@include('errors.minimal', [
    'code' => isset($exception) ? $exception->getStatusCode() : 500,
    'title' => __('documents.errors.500.title'),
    'headline' => __('documents.errors.500.title'),
    'message' => __('documents.errors.500.message'),
    'hint' => __('documents.errors.500.hint'),
    'actions' => [[__('documents.errors.home'), '/', true], [__('documents.errors.contact'), '/contact']],
    'reference' => $reference,
])
