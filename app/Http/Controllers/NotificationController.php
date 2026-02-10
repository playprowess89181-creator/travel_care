<?php

namespace App\Http\Controllers;

use App\Models\Notification;
use App\Services\NotificationService;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use InvalidArgumentException;

class NotificationController extends Controller
{
    public function index(Request $request, NotificationService $notificationService)
    {
        $user = Auth::user();

        $limit = (int) $request->query('limit', 20);
        $limit = max(1, min($limit, 100));

        [$notifications, $unreadCount] = $notificationService->fetchForUser($user, $limit);

        return response()->json([
            'success' => true,
            'unread_count' => $unreadCount,
            'notifications' => $notifications,
        ]);
    }

    public function unreadCount(NotificationService $notificationService)
    {
        $user = Auth::user();

        return response()->json([
            'success' => true,
            'unread_count' => $notificationService->unreadCountForUser($user),
        ]);
    }

    public function markAsRead(Request $request, Notification $notification, NotificationService $notificationService)
    {
        try {
            $user = Auth::user();
            $updated = $notificationService->markAsReadForUser($user, $notification);

            return response()->json([
                'success' => true,
                'notification' => $updated,
            ]);
        } catch (InvalidArgumentException $e) {
            return response()->json([
                'success' => false,
                'message' => $e->getMessage(),
            ], 403);
        }
    }

    public function markAllAsRead(Request $request, NotificationService $notificationService)
    {
        $user = Auth::user();
        $updated = $notificationService->markAllAsReadForUser($user);

        return response()->json([
            'success' => true,
            'updated' => $updated,
        ]);
    }
}
