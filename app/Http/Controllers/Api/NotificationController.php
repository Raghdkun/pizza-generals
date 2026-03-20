<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Http\Resources\NotificationResource;
use App\Models\Notification;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;

class NotificationController extends Controller
{
    public function index(Request $request): AnonymousResourceCollection
    {
        $request->validate([
            'user_id' => ['required', 'integer'],
            'status' => ['sometimes', 'in:read,unread,all'],
            'per_page' => ['sometimes', 'integer', 'min:1', 'max:100'],
        ]);

        $query = Notification::forUser($request->integer('user_id'))
            ->orderByDesc('created_at');

        $status = $request->input('status', 'all');
        if ($status === 'unread') {
            $query->unread();
        } elseif ($status === 'read') {
            $query->read();
        }

        return NotificationResource::collection(
            $query->paginate($request->integer('per_page', 15))
        );
    }

    public function show(Notification $notification): NotificationResource
    {
        return new NotificationResource($notification);
    }

    public function markAsRead(Notification $notification): NotificationResource
    {
        $notification->markAsRead();

        return new NotificationResource($notification->fresh());
    }

    public function markAllAsRead(Request $request): JsonResponse
    {
        $request->validate([
            'user_id' => ['required', 'integer'],
        ]);

        $count = Notification::forUser($request->integer('user_id'))
            ->unread()
            ->update(['read_at' => now()]);

        return response()->json([
            'message' => 'Notifications marked as read.',
            'count' => $count,
        ]);
    }
}
