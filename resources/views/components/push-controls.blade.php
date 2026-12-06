<section class="form-section p-3" data-push-controls
    data-public-key="{{ config('webpush.vapid.public_key') }}"
    data-store-url="{{ route('push-subscriptions.store') }}"
    data-status-url="{{ route('push-subscriptions.status') }}"
    data-delete-url="{{ route('push-subscriptions.destroy') }}"
    data-csrf="{{ csrf_token() }}"
    data-copy="{{ json_encode(__('push')) }}">
    <h2>{{ __('push.title') }}</h2>
    <p>{{ __('push.description') }}</p>
    <p class="text-secondary small">{{ __('push.iphone') }}</p>
    <button type="button" class="btn btn-primary" data-push-enable disabled>{{ __('push.enable') }}</button>
    <button type="button" class="btn btn-outline" data-push-disable hidden>{{ __('push.disable') }}</button>
    <p class="mt-2 mb-0" role="status" aria-live="polite" data-push-status>{{ __('push.loading') }}</p>
</section>
