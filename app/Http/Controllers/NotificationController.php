<?php

namespace App\Http\Controllers;

use Illuminate\Contracts\View\View;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;

class NotificationController extends Controller
{
    public function index(Request $request): View
    {
        $filters = $request->validate(['status' => ['nullable', 'in:all,unread']]);
        $notifications = $request->user()->notifications()
            ->when(($filters['status'] ?? 'all') === 'unread', fn ($query) => $query->unread())
            ->latest()->paginate(20)->withQueryString();

        return view('notifications.index', compact('notifications', 'filters'));
    }

    public function read(Request $request, string $notification): RedirectResponse
    {
        $request->user()->notifications()->findOrFail($notification)->markAsRead();

        return back()->with('status', __('Notification marquée comme lue.'));
    }

    public function readAll(Request $request): RedirectResponse
    {
        $request->user()->unreadNotifications()->update(['read_at' => now()]);

        return back()->with('status', __('Toutes les notifications ont été marquées comme lues.'));
    }
}
