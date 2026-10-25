<?php

namespace App\Http\Controllers\v1\Notification;

use App\Http\Controllers\Controller;
use App\Http\Resources\Notification\NotificationResource;
use App\Notifications\Meeting\MeetingActionNotification;
use App\Notifications\Meeting\MeetingRequestNotification;
use App\Notifications\Task\TaskNotification;
use App\Services\Notification\NotificationService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\ResourceCollection;
use Illuminate\Validation\Rule;

class NotificationController extends Controller
{
    public function __construct(protected NotificationService $service) {}

    public function index(Request $request): ResourceCollection|JsonResponse
    {
        $filters = $request->validate([
            'filter' => 'nullable|in:all,unread',
            'paginate' => 'nullable|integer|min:1|max:50',
            'page' => 'nullable|integer|min:1',
        ]);

        return NotificationResource::collection($this->service->getAllNotification($filters))
            ->additional(['unread_count' => $this->service->unreadCount()]);
    }

    public function unreadCount(): JsonResponse
    {
        return successResponse(['unread_count' => $this->service->unreadCount()]);
    }

    public function markRead(string $notification): JsonResponse
    {
        return successResponse(['unread_count' => $this->service->markRead($notification)]);
    }

    public function markAllRead(): JsonResponse
    {
        return successResponse(['unread_count' => $this->service->markAllRead()], 'All notifications marked as read.');
    }

    public function preferences(): JsonResponse
    {
        return successResponse($this->service->preferences());
    }

    public function updatePreferences(Request $request): JsonResponse
    {
        $data = $request->validate([
            'settings' => 'required|array',
            'settings.*' => 'boolean',
        ]);
        $unknown = array_diff(array_keys($data['settings']), [...array_keys(TaskNotification::KINDS), ...array_keys(MeetingActionNotification::KINDS), ...array_keys(MeetingRequestNotification::KINDS)]);
        $request->validate(['settings' => [Rule::prohibitedIf($unknown !== [])]], ['settings.prohibited' => 'Unknown notification kind.']);

        return successResponse($this->service->updatePreferences($data['settings']), 'Notification settings saved.');
    }
}
