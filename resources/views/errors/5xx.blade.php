@include('errors.layout', ['code' => $exception->getStatusCode(), 'title' => __('errors.5xx.title'), 'description' => __('errors.5xx.description')])
