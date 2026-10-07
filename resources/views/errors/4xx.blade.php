@include('errors.minimal', [
    'code' => isset($exception) ? $exception->getStatusCode() : 400,
    'title' => __('documents.errors.4xx.title'),
    'headline' => __('documents.errors.4xx.title'),
    'message' => __('documents.errors.4xx.message'),
    'actions' => [[__('documents.errors.home'), '/', true], [__('documents.errors.contact'), '/contact']],
])
