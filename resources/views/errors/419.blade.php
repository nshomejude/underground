@php
    $returnUrl = '/';
    try {
        $previous = url()->previous();
        if (is_string($previous) && $previous !== '' && $previous !== url()->full()) {
            $returnUrl = $previous;
        }
    } catch (\Throwable) {
    }
@endphp
@include('errors._shell', [
    'code' => 419,
    'title' => __('documents.errors.419.title'),
    'headline' => __('documents.errors.419.title'),
    'message' => __('documents.errors.419.message'),
    'hint' => __('documents.errors.419.hint'),
    'actions' => [[__('documents.errors.reload'), $returnUrl, true], [__('documents.errors.home'), '/']],
])
