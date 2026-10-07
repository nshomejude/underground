@include('errors.minimal', [
    'code' => 401,
    'title' => __('documents.errors.401.title'),
    'headline' => __('documents.errors.401.title'),
    'message' => __('documents.errors.401.message'),
    'actions' => [[__('documents.errors.sign_in'), '/login', true], [__('documents.errors.home'), '/']],
])
