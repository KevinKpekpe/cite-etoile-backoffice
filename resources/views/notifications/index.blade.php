<x-layouts.app :title="__('notifications.title')">
    <div class="flex flex-col gap-6">
        <div class="flex flex-wrap items-end justify-between gap-4">
            <div>
                <h1 class="text-3xl font-bold">{{ __('notifications.title') }}</h1>
                <p class="text-slate-600">{{ __('notifications.subtitle') }}</p>
            </div>
            @if(auth()->user()->unreadNotifications()->exists())
                <form method="POST" action="{{ route('notifications.read-all') }}">
                    @csrf
                    @method('PATCH')
                    <button class="rounded-lg border border-slate-300 bg-white px-4 py-2 text-sm font-semibold">{{ __('notifications.mark_all_read') }}</button>
                </form>
            @endif
        </div>

        <div class="flex gap-2">
            <a href="{{ route('notifications.index') }}" @class(['rounded-full px-4 py-2 text-sm font-semibold', 'bg-slate-950 text-white' => ($filters['status'] ?? 'all') === 'all', 'bg-white text-slate-700' => ($filters['status'] ?? 'all') !== 'all'])>{{ __('notifications.all') }}</a>
            <a href="{{ route('notifications.index', ['status' => 'unread']) }}" @class(['rounded-full px-4 py-2 text-sm font-semibold', 'bg-slate-950 text-white' => ($filters['status'] ?? '') === 'unread', 'bg-white text-slate-700' => ($filters['status'] ?? '') !== 'unread'])>{{ __('notifications.unread') }} ({{ auth()->user()->unreadNotifications()->count() }})</a>
        </div>

        <div class="flex flex-col gap-3">
            @forelse($notifications as $notification)
                @php
                    $notificationTitle = isset($notification->data['title_key']) ? __($notification->data['title_key']) : ($notification->data['title'] ?? __('notifications.singular'));
                    $notificationMessage = isset($notification->data['message_key']) ? __($notification->data['message_key'], $notification->data['message_parameters'] ?? []) : ($notification->data['message'] ?? '');
                @endphp
                <article @class(['rounded-xl border bg-white p-5 shadow-sm', 'border-amber-400' => $notification->unread(), 'border-slate-200' => $notification->read()])>
                    <div class="flex flex-wrap items-start justify-between gap-4">
                        <div class="min-w-0">
                            <div class="flex items-center gap-2">
                                <h2 class="font-bold">{{ $notificationTitle }}</h2>
                                @if($notification->unread())
                                    <span class="rounded-full bg-amber-100 px-2 py-0.5 text-xs font-semibold text-amber-800">{{ __('notifications.new') }}</span>
                                @endif
                            </div>
                            <p class="mt-1 text-sm text-slate-600">{{ $notificationMessage }}</p>
                            <p class="mt-2 text-xs text-slate-400">{{ $notification->created_at->diffForHumans() }}</p>
                        </div>
                        <div class="flex items-center gap-3">
                            @if(isset($notification->data['action_url']))
                                <a href="{{ $notification->data['action_url'] }}" class="text-sm font-semibold text-amber-700">{{ __('notifications.view_record') }}</a>
                            @endif
                            @if($notification->unread())
                                <form method="POST" action="{{ route('notifications.read', $notification) }}">
                                    @csrf
                                    @method('PATCH')
                                    <button class="text-sm text-slate-600 underline">{{ __('notifications.mark_read') }}</button>
                                </form>
                            @endif
                        </div>
                    </div>
                </article>
            @empty
                <x-ui.empty-state :title="__('notifications.empty_title')" :message="__('notifications.empty_message')" />
            @endforelse
        </div>

        {{ $notifications->links() }}
    </div>
</x-layouts.app>
