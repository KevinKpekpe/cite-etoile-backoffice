<x-layouts.app :title="__('construction.title')">
    <div class="resource-page">
        <header class="resource-heading">
            <div><p class="app-kicker">{{ $subscription->subscription_number }}</p><h1 class="resource-heading__title">{{ __('construction.title') }}</h1></div>
            <a class="btn btn-outline-secondary resource-button" href="{{ route($staff ? 'subscriptions.show' : 'portal.subscriptions.show', $subscription) }}">{{ __('construction.back') }}</a>
        </header>
        <section class="form-section">
            <div class="form-section__header"><div><h2>{{ __('construction.progress') }} — {{ $current?->progress ?? 0 }} %</h2><p>{{ __('construction.'.($current?->status ?? 'not_started')) }}</p></div></div>
            <div class="form-section__body">
                <div class="progress" role="progressbar" aria-label="{{ __('construction.progress') }}" aria-valuenow="{{ $current?->progress ?? 0 }}" aria-valuemin="0" aria-valuemax="100"><div class="progress-bar bg-primary" style="width: {{ $current?->progress ?? 0 }}%"></div></div>
                @if($current?->estimated_delivery_at)<p class="resource-heading__description mt-3">{{ __('construction.estimated_delivery_at') }} : {{ $current->estimated_delivery_at->format('d/m/Y') }}</p>@endif
            </div>
        </section>
        @if($staff)
            @can('subscriptions.update')
                <section class="form-section">
                    <div class="form-section__header"><span class="form-section__number"><i class="bi bi-building" aria-hidden="true"></i></span><div><h2>{{ __('construction.new_update') }}</h2><p>{{ __('construction.draft_saved') }}</p></div></div>
                    <form method="POST" enctype="multipart/form-data" action="{{ $editing ? route('construction.update', [$subscription, $editing]) : route('construction.store', $subscription) }}" class="form-section__body form-page__content">
                        @csrf
                        @if($editing) @method('PUT') @endif
                        <div class="form-grid">
                            @foreach(['title' => 'headline', 'work_date' => 'work_date', 'progress' => 'progress', 'started_at' => 'started_at', 'estimated_delivery_at' => 'estimated_delivery_at'] as $field => $label)
                                <label class="form-field"><span class="form-field__label">{{ __('construction.'.$label) }}</span><input class="form-control" name="{{ $field }}" type="{{ $field === 'progress' ? 'number' : (in_array($field, ['work_date', 'started_at', 'estimated_delivery_at']) ? 'date' : 'text') }}" value="{{ old($field, $editing ? (in_array($field, ['work_date', 'started_at', 'estimated_delivery_at']) ? $editing->{$field}?->format('Y-m-d') : $editing->{$field}) : ($field === 'progress' ? ($current?->progress ?? 0) : null)) }}" @if($field === 'progress') min="0" max="100" @endif @required(in_array($field, ['title', 'work_date', 'progress']))>@error($field)<span class="form-field__error">{{ $message }}</span>@enderror</label>
                            @endforeach
                            <label class="form-field"><span class="form-field__label">{{ __('construction.status') }}</span><select class="form-select" name="status">@foreach(\App\Models\ConstructionUpdate::STATUSES as $status)<option value="{{ $status }}" @selected(old('status', $editing?->status ?? $current?->status) === $status)>{{ __('construction.'.$status) }}</option>@endforeach</select>@error('status')<span class="form-field__error">{{ $message }}</span>@enderror</label>
                            @foreach(['description' => 'description_field', 'next_step' => 'next_step', 'regression_reason' => 'regression_reason'] as $field => $label)
                                <label class="form-field form-grid__wide"><span class="form-field__label">{{ __('construction.'.$label) }}</span><textarea class="form-control" name="{{ $field }}" rows="3" @required($field === 'description')>{{ old($field, $editing?->{$field}) }}</textarea>@error($field)<span class="form-field__error">{{ $message }}</span>@enderror</label>
                            @endforeach
                            @unless($editing)<label class="form-field form-grid__wide"><span class="form-field__label">{{ __('construction.photos') }}</span><input type="file" class="form-control" name="photos[]" multiple accept="image/jpeg,image/png,image/webp">@foreach($errors->get('photos*') as $messages)@foreach($messages as $message)<span class="form-field__error">{{ $message }}</span>@endforeach
                            @endforeach</label>@endunless
                        </div>
                        <div class="form-actions"><button class="btn btn-primary">{{ __('construction.save_draft') }}</button></div>
                    </form>
                </section>
            @endcan
        @endif
        @error('progress')<p class="form-field__error">{{ $message }}</p>@enderror
        @error('publication')<p class="form-field__error">{{ $message }}</p>@enderror
        @forelse($updates as $update)
            <article class="resource-table">
                <header class="resource-table__header"><div><h2>{{ $update->title }}</h2><p>{{ $update->work_date->format('d/m/Y') }} · {{ $update->progress }} % · {{ __('construction.'.$update->status) }}</p></div><span class="status-badge status-badge--{{ $update->published_at ? 'active' : 'pending' }}">{{ __('construction.'.($update->published_at ? 'published' : 'draft')) }}</span></header>
                <div class="form-section__body">
                    <p class="construction-update-copy text-break">{{ $update->description }}</p>
                    @if($update->next_step)<p class="text-break"><strong>{{ __('construction.next_step') }} :</strong> {{ $update->next_step }}</p>@endif
                    @if($update->regression_reason)<p class="text-break"><strong>{{ __('construction.regression_reason') }} :</strong> {{ $update->regression_reason }}</p>@endif
                    <div class="row g-3">
                        @foreach($update->photos ?? [] as $index => $photo)
                            <div class="col-12 col-sm-6 col-lg-4"><a href="{{ route($staff ? 'construction.photo' : 'portal.construction.photo', [$subscription, $update, $index]) }}"><img loading="lazy" class="construction-update-photo" src="{{ route($staff ? 'construction.photo' : 'portal.construction.photo', [$subscription, $update, $index]) }}" alt="{{ $update->title }} — {{ $index + 1 }}"></a></div>
                        @endforeach
                    </div>
                    @if($staff && ! $update->published_at)
                        @can('subscriptions.update')
                            <div class="d-flex flex-wrap gap-2 mt-3">
                                <a class="btn btn-sm btn-outline-secondary resource-button" href="{{ route('construction.index', [$subscription, 'edit' => $update->id]) }}">{{ __('construction.edit_draft') }}</a>
                                <form method="POST" action="{{ route('construction.publish', [$subscription, $update]) }}">
                                    @csrf
                                    <button class="btn btn-sm btn-app-primary resource-button"><i class="bi bi-send" aria-hidden="true"></i>{{ __('construction.publish') }}</button>
                                </form>
                            </div>
                        @endcan
                    @endif
                </div>
            </article>
        @empty
            <div class="resource-empty"><strong>{{ __('construction.empty') }}</strong></div>
        @endforelse
        @if($updates->hasPages())<div class="resource-pagination">{{ $updates->links() }}</div>@endif
    </div>
</x-layouts.app>
