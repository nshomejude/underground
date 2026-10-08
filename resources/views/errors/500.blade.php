@php
    $reference = strtoupper(bin2hex(random_bytes(4)));
    try {
        logger()->error('Error page 500 shown', ['reference' => $reference, 'path' => request()->path()]);
    } catch (\Throwable) {
    }
@endphp
@include('errors.minimal', [
    'code' => 500,
    'title' => __('documents.errors.500.title'),
    'headline' => __('documents.errors.500.title'),
    'message' => __('documents.errors.500.message'),
    'hint' => __('documents.errors.500.hint'),
    'actions' => [[__('documents.errors.home'), '/', true], [__('documents.errors.contact'), '/contact']],
    'reference' => $reference,
])
