<section class="form-section" data-push-controls
    data-public-key="{{ config('webpush.vapid.public_key') }}"
    data-store-url="{{ route('push-subscriptions.store') }}"
    data-status-url="{{ route('push-subscriptions.status') }}"
    data-delete-url="{{ route('push-subscriptions.destroy') }}"
    data-csrf="{{ csrf_token() }}"
    data-copy="{{ json_encode(__('push')) }}">
    <div class="form-section__header">
        <span class="form-section__number"><i class="bi bi-bell" aria-hidden="true"></i></span>
        <div><h2>{{ __('push.title') }}</h2><p>{{ __('push.description') }}</p></div>
    </div>
    <div class="form-section__body">
        <p class="resource-heading__description mb-3">{{ __('push.iphone') }}</p>
        <div class="d-flex flex-wrap gap-2">
            <button type="button" class="btn btn-sm btn-app-primary resource-button" data-push-enable disabled>{{ __('push.enable') }}</button>
            <button type="button" class="btn btn-sm btn-outline-secondary resource-button" data-push-disable hidden>{{ __('push.disable') }}</button>
        </div>
        <p class="resource-heading__description mt-2 mb-0" role="status" aria-live="polite" data-push-status>{{ __('push.loading') }}</p>
    </div>
</section>
