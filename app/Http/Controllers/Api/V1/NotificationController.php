<?php

namespace App\Http\Controllers\Api\V1;

use App\Exceptions\BusinessException;
use App\Http\Controllers\Controller;
use App\Http\Resources\V1\NotificationResource;
use App\Traits\ApiV1Response;
use Illuminate\Http\Request;

/**
 * Contract §4.4. The wire id is the notification's integer `number`.
 * Gym-side accounts may pass ?gym_id= to see that gym's notifications plus the account-wide ones.
 */
class NotificationController extends Controller
{
    use ApiV1Response;

    public function index(Request $request)
    {
        $notifications = $this->scoped($request)
            ->when($request->boolean('unread'), fn ($q) => $q->whereNull('read_at'))
            ->latest()
            ->orderByDesc('number')
            ->paginate($this->perPage());

        return $this->paginated($notifications, NotificationResource::class);
    }

    public function unreadCount(Request $request)
    {
        return $this->data(['unread_count' => $this->scoped($request)->whereNull('read_at')->count()]);
    }

    public function read(Request $request, int $id)
    {
        $notification = $request->user()->notifications()->where('number', $id)->first()
            ?? throw BusinessException::notFound(__('Notification not found.'));
        $notification->read_at ??= now();
        $notification->save();

        return $this->message(__('Marked as read.'));
    }

    public function readAll(Request $request)
    {
        $this->scoped($request)->whereNull('read_at')->update(['read_at' => now()]);

        return $this->message(__('All notifications marked as read.'));
    }

    private function scoped(Request $request)
    {
        $gymId = $request->integer('gym_id');

        return $request->user()->notifications()
            ->when($gymId > 0, fn ($q) => $q->where(fn ($g) => $g->where('gym_id', $gymId)->orWhereNull('gym_id')));
    }
}
