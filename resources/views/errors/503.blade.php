{{-- Also the maintenance page (php artisan down). --}}
@php
    $reference = strtoupper(bin2hex(random_bytes(4)));
    $note = '';
    try {
        $note = isset($exception) ? trim((string) $exception->getMessage()) : '';
    } catch (\Throwable) {
    }
    if ($note === '') {
        $note = __('documents.errors.503.message');
    }
@endphp
@include('errors.minimal', [
    'code' => 503,
    'title' => __('documents.errors.503.title'),
    'headline' => __('documents.errors.503.title'),
    'message' => $note,
    'hint' => __('documents.errors.503.hint'),
    'actions' => [[__('documents.errors.retry'), '/', true]],
    'reference' => $reference,
    'refresh' => 60,
])
