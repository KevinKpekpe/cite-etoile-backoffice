@include('errors.layout', ['code' => $exception->getStatusCode(), 'title' => __('errors.4xx.title'), 'description' => __('errors.4xx.description')])
