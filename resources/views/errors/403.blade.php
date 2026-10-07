@include('errors._shell', [
    'code' => 403,
    'title' => __('documents.errors.403.title'),
    'headline' => __('documents.errors.403.title'),
    'message' => __('documents.errors.403.message'),
    'actions' => [[__('documents.errors.home'), '/', true], [__('documents.errors.contact'), '/contact']],
    'withAccount' => true,
])
