<?php
namespace App\Services\Dashboard;

use App\Enums\UserTypeEnum;
use App\Models\SendNotification;
use App\Jobs\BroadcastNotification;
use App\Services\AuditLogger;

/**
 * Admin broadcast notifications to trainees, gym owners or everyone
 * (stored in-app + FCM push, sent by a queued job).
 */
class SendNotificationService
{
    public function __construct(public SendNotification $model)
    {}

    public function index()
    {
        return $this->model->with('sender')->latest()->paginate(10);
    }

    public function store(array $data): SendNotification
    {
        $payload = [
            'type'     => 'admin_broadcast',
            'title_ar' => $data['title_ar'],
            'title_en' => $data['title_en'],
            'body_ar'  => $data['body_ar'],
            'body_en'  => $data['body_en'],
        ];

        // The count is taken now for the history table; the sending runs in the background
        $count = BroadcastNotification::recipients($data['audience'])->count();
        BroadcastNotification::dispatch($payload, $data['audience']);

        $notification = $this->model->create($data + ['recipients' => $count, 'sent_by' => auth()->id()]);
        AuditLogger::log('broadcast_sent', $notification, [], ['audience' => $data['audience'], 'recipients' => $count]);

        return $notification;
    }

    public function destroy($id)
    {
        $notification = $this->model->findOrFail($id);
        $notification->delete();

        return $notification;
    }

    public static function audiences(): array
    {
        return ['all', UserTypeEnum::TRAINEE->value, UserTypeEnum::GYM->value];
    }
}
