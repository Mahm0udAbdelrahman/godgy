<?php

namespace App\Http\Resources\V1;

use App\Support\ApiFormat as F;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * Contract §3.6 Notification. `id` is the row's numeric `number` (the UUID stays internal).
 */
class NotificationResource extends JsonResource
{
    public function toArray(Request $request): array
    {
        $lang = app()->getLocale() === 'en' ? 'en' : 'ar';
        $data = $this->data;

        return [
            'id'         => (int) $this->number,
            'title'      => $data['title_' . $lang] ?? '',
            'body'       => $data['body_' . $lang] ?? '',
            'type'       => (string) ($data['type'] ?? ''),
            'is_read'    => $this->read_at !== null,
            'created_at' => F::timestamp($this->created_at),
            'deep_link'  => $data['deep_link'] ?? self::deepLink($data),
        ];
    }

    /**
     * In-app path for the notification's subject. ⚠️ The path set is still to be agreed with the app team.
     */
    private static function deepLink(array $data): ?string
    {
        return match (true) {
            isset($data['gym_request_id']) || isset($data['subscription_freeze_id']) && ($data['for_owner'] ?? false) => '/owner/requests',
            isset($data['booking_id'])            => '/trainee/bookings',
            isset($data['subscription_sale_id'])  => '/trainee/market',
            isset($data['subscription_id'])       => '/trainee/plans',
            isset($data['marketing_ad_id'])       => '/marketing',
            isset($data['gym_id'])                => '/gym/' . $data['gym_id'],
            default                               => null,
        };
    }
}
