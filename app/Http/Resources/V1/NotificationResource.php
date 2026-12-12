<?php

namespace App\Http\Resources\V1;

use App\Support\ApiFormat as F;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * Contract §3.6 Notification. `id` is the row's numeric `number` (the UUID stays internal).
 * `gym_id` (gym side) and `data` (ids / amounts) are additive keys (docs/NOTIFICATIONS_SYSTEM.md §4.1).
 */
class NotificationResource extends JsonResource
{
    public function toArray(Request $request): array
    {
        $lang = app()->getLocale() === 'en' ? 'en' : 'ar';
        $data = (array) $this->data;

        return [
            'id'         => (int) $this->number,
            'title'      => $data['title_' . $lang] ?? '',
            'body'       => $data['body_' . $lang] ?? '',
            'type'       => (string) ($data['type'] ?? ''),
            'is_read'    => $this->read_at !== null,
            'created_at' => F::timestamp($this->created_at),
            'deep_link'  => array_key_exists('deep_link', $data) ? $data['deep_link'] : self::legacyDeepLink($data),
            'gym_id'     => $this->gym_id ? (int) $this->gym_id : null,
            'data'       => (object) ($data['data'] ?? self::legacyData($data)),
        ];
    }

    /**
     * Rows written before the notifications system: their subject's screen in the deep-link registry.
     */
    private static function legacyDeepLink(array $data): ?string
    {
        $owner = $data['for_owner'] ?? false;

        return match (true) {
            isset($data['gym_request_id']) || isset($data['subscription_freeze_id']) || ($owner && isset($data['booking_id'])) => '/owner/requests',
            isset($data['topup_request_id'])      => '/owner/package',
            isset($data['booking_id'])            => '/trainee/bookings',
            isset($data['subscription_sale_id'])  => '/trainee/market',
            isset($data['subscription_id'])       => '/trainee/plan',
            isset($data['marketing_ad_id'])       => '/owner/marketing',
            isset($data['gym_id'])                => '/gym/' . $data['gym_id'],
            default                               => null,
        };
    }

    private static function legacyData(array $data): array
    {
        return array_filter(array_intersect_key($data, array_flip([
            'booking_id', 'subscription_id', 'subscription_sale_id', 'gym_request_id', 'topup_request_id', 'marketing_ad_id', 'gym_id',
        ])), fn ($v) => $v !== null);
    }
}
