@include('errors._shell', [
    'code' => 405,
    'title' => __('documents.errors.405.title'),
    'headline' => __('documents.errors.405.title'),
    'message' => __('documents.errors.405.message'),
    'actions' => [[__('documents.errors.home'), '/', true], [__('documents.errors.contact'), '/contact']],
])
