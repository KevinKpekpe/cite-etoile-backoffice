<x-layouts.app :title="__('notifications.title')">
    @php
        $unreadCount = auth()->user()->unreadNotifications()->count();
        $statusFilter = $filters['status'] ?? 'all';
    @endphp
    <div class="resource-page">
        <header class="resource-heading">
            <div>
                <h1 class="resource-heading__title">{{ __('notifications.title') }}</h1>
                <p class="resource-heading__description">{{ __('notifications.subtitle') }}</p>
            </div>
            @if($unreadCount > 0)
                <form method="POST" action="{{ route('notifications.read-all') }}" class="resource-heading__actions">
                    @csrf
                    @method('PATCH')
                    <button class="btn btn-primary" type="submit"><i class="bi bi-check2-all" aria-hidden="true"></i>{{ __('notifications.mark_all_read') }}</button>
                </form>
            @endif
        </header>

        <x-push-controls />

        <div class="resource-filters d-block">
            <nav class="d-flex flex-wrap gap-2" aria-label="{{ __('notifications.title') }}">
                <a href="{{ route('notifications.index') }}" class="chart-tab {{ $statusFilter === 'all' ? 'active' : '' }}" @if($statusFilter === 'all') aria-current="page" @endif>{{ __('notifications.all') }}</a>
                <a href="{{ route('notifications.index', ['status' => 'unread']) }}" class="chart-tab {{ $statusFilter === 'unread' ? 'active' : '' }}" @if($statusFilter === 'unread') aria-current="page" @endif>{{ __('notifications.unread') }} <span class="filter-count">{{ $unreadCount }}</span></a>
            </nav>
        </div>

        <section class="resource-table" aria-labelledby="notification-list-title">
            <div class="resource-table__header">
                <h2 id="notification-list-title">{{ __('notifications.title') }}</h2>
                <span class="status-badge status-badge--neutral">{{ trans_choice('notifications.unread_count', $unreadCount, ['count' => $unreadCount]) }}</span>
            </div>
            @forelse($notifications as $notification)
                @php
                    $notificationTitle = isset($notification->data['title_key']) ? __($notification->data['title_key']) : ($notification->data['title'] ?? __('notifications.singular'));
                    $notificationMessage = isset($notification->data['message_key']) ? __($notification->data['message_key'], $notification->data['message_parameters'] ?? []) : ($notification->data['message'] ?? '');
                    $isOverdue = ($notification->data['type'] ?? '') === 'overdue';
                @endphp
                <article class="notification-row">
                    <span class="status-badge {{ $isOverdue ? 'status-badge--danger' : 'status-badge--pending' }} p-2 flex-shrink-0" aria-hidden="true"><i class="bi {{ $isOverdue ? 'bi-exclamation-triangle' : 'bi-bell' }} fs-5"></i></span>
                    <div class="notification-row__content">
                        <div class="d-flex flex-wrap align-items-center gap-2 mb-2">
                            <h3 class="notification-row__title">{{ $notificationTitle }}</h3>
                            @if($notification->unread())<span class="status-badge status-badge--active">{{ __('notifications.new') }}</span>@endif
                        </div>
                        <p class="resource-heading__description mb-2">{{ $notificationMessage }}</p>
                        @if(isset($notification->data['details']))
                            <p class="resource-heading__description mb-2 whitespace-pre-wrap text-break">{{ $notification->data['details'] }}</p>
                        @endif
                        <time class="resource-data-table__secondary small" datetime="{{ $notification->created_at->toIso8601String() }}" title="{{ $notification->created_at->format('d/m/Y H:i') }}">{{ $notification->created_at->diffForHumans() }}</time>
                        </div>
                    <div class="notification-row__actions">
                            @if(isset($notification->data['action_url']))
                                <a href="{{ $notification->data['action_url'] }}" class="btn btn-sm btn-outline-secondary resource-button"><i class="bi bi-arrow-up-right" aria-hidden="true"></i>{{ __('notifications.view_record') }}</a>
                            @endif
                            @if($notification->unread())
                                <form method="POST" action="{{ route('notifications.read', $notification) }}">
                                    @csrf
                                    @method('PATCH')
                                    <button class="btn btn-sm btn-outline-secondary resource-button" type="submit"><i class="bi bi-check2" aria-hidden="true"></i>{{ __('notifications.mark_read') }}</button>
                                </form>
                            @endif
                        </div>
                    </div>
                </article>
            @empty
                <div class="resource-empty">
                    <i class="bi bi-bell-slash fs-3" aria-hidden="true"></i>
                    <strong>{{ __('notifications.empty_title') }}</strong>
                    <span>{{ __('notifications.empty_message') }}</span>
                </div>
            @endforelse
        </section>
        @if($notifications->hasPages())
            <div class="resource-pagination">{{ $notifications->links() }}</div>
        @endif
    </div>
</x-layouts.app>
