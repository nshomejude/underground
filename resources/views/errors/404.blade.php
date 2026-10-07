@include('errors._shell', [
    'code' => 404,
    'title' => __('documents.errors.404.title'),
    'headline' => __('documents.errors.404.title'),
    'message' => __('documents.errors.404.message'),
    'actions' => [[__('documents.errors.home'), '/', true], [__('documents.errors.contact'), '/contact']],
    'withAccount' => true,
])
