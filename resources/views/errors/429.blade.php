@php
    $retry = null;
    try {
        $retry = isset($exception) ? ($exception->getHeaders()['Retry-After'] ?? null) : null;
    } catch (\Throwable) {
    }
    $seconds = is_numeric($retry) ? max(1, (int) $retry) : null;
    $hint = $seconds === null
        ? __('documents.errors.429.hint')
        : ($seconds >= 90
            ? __('documents.errors.429.hint_minutes', ['n' => (int) ceil($seconds / 60)])
            : __('documents.errors.429.hint_seconds', ['n' => $seconds]));
@endphp
@include('errors._shell', [
    'code' => 429,
    'title' => __('documents.errors.429.title'),
    'headline' => __('documents.errors.429.title'),
    'message' => __('documents.errors.429.message'),
    'hint' => $hint,
    'actions' => [[__('documents.errors.home'), '/', true], [__('documents.errors.contact'), '/contact']],
])
