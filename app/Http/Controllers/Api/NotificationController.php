<?php

namespace App\Http\Controllers\Api;

use App\Http\Resources\Api\NotificationResource;
use App\Models\AdminNotification;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

final class NotificationController extends ApiResourceController
{
    protected string $modelClass = AdminNotification::class;

    protected string $resourceClass = NotificationResource::class;

    public function legacyUserNotifications(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'to_user_id' => ['required', 'integer'],
            'user_id' => ['nullable', 'integer'],
            'unread' => ['nullable', 'boolean'],
        ]);

        return $this->notificationsForUser(
            $request,
            (int) $validated['to_user_id'],
            $request->boolean('unread')
        );
    }

    public function userNotifications(Request $request, int $userId): JsonResponse
    {
        return $this->notificationsForUser($request, $userId, false);
    }

    public function unreadUserNotifications(Request $request, int $userId): JsonResponse
    {
        return $this->notificationsForUser($request, $userId, true);
    }

    public function markAsRead(Request $request, int $id): JsonResponse
    {
        $notification = AdminNotification::query()->findOrFail($id);

        if ((int) $request->user()->id !== (int) $notification->to_user_id) {
            return $this->notAuthorizedResponse();
        }

        $notification->is_read = true;
        $notification->save();

        return $this->handleResponse(NotificationResource::make($notification->refresh()->load(['fromUser', 'toUser', 'media', 'product', 'comment'])), $this->apiMessage('updated'));
    }

    public function markAllAsRead(Request $request, int $userId): JsonResponse
    {
        if ((int) $request->user()->id !== $userId) {
            return $this->notAuthorizedResponse();
        }

        AdminNotification::query()
            ->where('to_user_id', $userId)
            ->where('is_read', false)
            ->update(['is_read' => true]);

        $notifications = AdminNotification::query()
            ->where('to_user_id', $userId)
            ->with(['fromUser', 'toUser', 'media', 'product', 'comment'])
            ->latest('id')
            ->paginate(10)
            ->withQueryString();

        return $this->handleResponse(NotificationResource::collection($notifications), $this->apiMessage('updated'), $notifications->lastPage(), $notifications->total());
    }

    private function notificationsForUser(Request $request, int $userId, bool $unread): JsonResponse
    {
        if ((int) $request->user()->id !== $userId || ($request->filled('user_id') && (int) $request->input('user_id') !== $userId)) {
            return $this->notAuthorizedResponse();
        }

        $notifications = AdminNotification::query()
            ->where('to_user_id', $userId)
            ->when($unread, fn ($query) => $query->where('is_read', false))
            ->with(['fromUser', 'toUser', 'media', 'product', 'comment'])
            ->latest('id')
            ->paginate(10)
            ->withQueryString();

        return $this->handleResponse(NotificationResource::collection($notifications), $this->apiMessage('find_all_success'), $notifications->lastPage(), $notifications->total());
    }

    private function notAuthorizedResponse(): JsonResponse
    {
        return $this->handleError(null, __('api.notification_not_authorized'), 403);
    }
}
