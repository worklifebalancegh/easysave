<?php

namespace App\Http\Controllers\Customer;

use App\Http\Controllers\Controller;
use Illuminate\Http\Request;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Response;
use Illuminate\Validation\Rule;

class NotificationController extends Controller
{
    //
    public function index(Request $request): Response
    {
        $filter = $request->validate([
            'status' => ['nullable', Rule::in(['all', 'unread', 'read'])],
        ])['status'] ?? 'all';

        $unreadCount = $request->user()->unreadNotifications()->count();
        $notifications = $request->user()
            ->notifications()
            ->when($filter === 'unread', fn ($query) => $query->whereNull('read_at'))
            ->when($filter === 'read', fn ($query) => $query->whereNotNull('read_at'))
            ->orderByDesc('created_at')->orderByDesc('id')
            ->paginate(15)->withQueryString();

        return response()->view(
            'customer.notifications.index',
            compact('notifications', 'filter', 'unreadCount')
        )->header('Cache-Control', 'private, no-store');
    }

    public function markAsRead(
        Request $request,
        string $notification
    ): RedirectResponse {
        $item = $request->user()
            ->notifications()
            ->whereKey($notification)
            ->firstOrFail();

        $item->markAsRead();

        return back()->with(
            'success',
            'Notification marked as read.'
        );
    }

    public function markAllAsRead(
        Request $request
    ): RedirectResponse {
        $request->user()
            ->unreadNotifications()
            ->update(['read_at' => now()]);

        return back()->with(
            'success',
            'All notifications marked as read.'
        );
    }

}
